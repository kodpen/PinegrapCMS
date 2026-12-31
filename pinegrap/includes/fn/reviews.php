<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Product reviews from verified buyers: who may review a product, the e-mail
 * that asks a buyer for a review, the rating each product keeps and the
 * aggregateRating its structured data prints.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: product reviews.
//
// A review is a comment on a product (comments.item_type 'product'), or on a
// product group that is sold as one product with options (display type
// 'select'). A browsing group is a category: what is written under it is about
// the category, not a review of something bought.
//
// Since 1 August 2026 the Turkish advertising rules let only people who bought
// a product review it, and forbid using a review whose purchase was not
// verified in advertising (Ticari Reklam ve Haksız Ticari Uygulamalar
// Yönetmeliği 28/B, RG 33297). So the comment form and add_comment.php ask for
// the purchase first: a finished order of the signed-in customer with the
// product in it, paid for or put on their account, that no review of the item
// names yet. Its id is kept on the comment (comments.verified_order_id), so
// one purchase opens one review and the next order of it opens the next.
//
// Staff - anyone who may edit the page - are not asked: what they write under
// a product is the store speaking, and it counts in no rating. The store's
// answer to a review itself is written in Comment Moderation
// (comments.seller_reply, seller_reply_at) and shown under the review.
//
// products.rating_avg and rating_count are worked out from the published,
// starred reviews of verified purchases only; a comment from before 2026.11.0
// is not one. A rating printed beside the product in search results is
// advertising, which is where an unverified review may not go.
// pg_review_refresh_products() works them out again after a write, and
// pg_review_refresh_all() catches what no write path told it about (a page
// deleted with its comments), once a day from the general job.
//
// Nothing here does anything until the 11.0.14 columns exist.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php');

/**
 * Whether the review columns of 2026.11.0 (11.0.14) are there.
 *
 * @return bool
 */
function pg_reviews_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('pg_schema_has')
            && pg_schema_has('comments', 'verified_order_id')
            && pg_schema_has('products', 'rating_avg')
            && pg_schema_has('products', 'rating_count');
    }

    return $ready;
}

/**
 * Whether a comment on this item is a product review.
 *
 * @param string $item_type          comments.item_type
 * @param string $group_display_type product_groups.display_type, for a group
 * @return bool
 */
function pg_review_item_is_product($item_type, $group_display_type = '')
{
    if ((string) $item_type === 'product') {
        return true;
    }

    return ((string) $item_type === 'product_group') && ((string) $group_display_type === 'select');
}

/**
 * Whether a comment on this item has to come from a verified purchase: a
 * product review, on a site where the review columns exist.
 *
 * @param string     $item_type comments.item_type
 * @param int|string $item_id   comments.item_id
 * @return bool
 */
function pg_review_gate_applies($item_type, $item_id)
{
    $item_type = (string) $item_type;
    $item_id = (int) $item_id;

    if (($item_id <= 0) || !in_array($item_type, array('product', 'product_group'), true) || !pg_reviews_ready()) {
        return false;
    }

    $display_type = '';

    if ($item_type === 'product_group') {
        $display_type = (string) db_page_value("SELECT display_type FROM product_groups WHERE id = '" . $item_id . "'");
    }

    return pg_review_item_is_product($item_type, $display_type);
}

/**
 * The SQL condition an orders row meets when its goods were bought: a finished
 * order (complete, or complete and exported) that is not still waiting for its
 * money - a bank transfer, or a payment its service left pending (PayPal
 * Checkout, a Stripe payment still processing), with paid_at still 0, a card
 * the store has yet to charge (pg_order_card_uncharged_sql()), or a
 * part its gift cards left unpaid (orders.gift_card_short), as
 * pg_order_awaiting_payment() reads it. An order with nothing to pay (total 0)
 * waits for no payment, nor does a bank transfer order from before the store
 * recorded payments (pg_transfer_payment_unknown_sql()).
 * An order put on the customer's account is a sale on credit and counts. A
 * cancelled order, a checkout that never finished and a cart do not, nor do
 * goods sent again: they are the first order's purchase.
 *
 * @return string
 */
function pg_review_bought_sql()
{
    $unknown = pg_transfer_payment_unknown_sql();
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_follow_counts.php');

    return "(orders.status IN ('complete', 'exported'))" . pg_order_gave_sql() . "
        AND (((orders.payment_method <> 'Offline Payment') AND NOT " . pg_order_payment_may_pend_sql('orders') . ") OR (orders.paid_at > 0) OR (orders.total <= 0) OR (orders.erp_on_account = 1)" . (($unknown !== '') ? ' OR ' . $unknown : '') . ')
        AND NOT ' . pg_order_card_uncharged_sql()
        . pg_order_gift_card_short_none_sql('orders', pg_order_gift_card_short_ready());
}

/**
 * The SQL condition order_items rows meet for the reviewed item: the product,
 * or any product of the group. A line saved for later in the cart was not
 * bought.
 *
 * @param string $item_type 'product' or 'product_group'
 * @param int    $item_id
 * @return string '' for any other item type
 */
function pg_review_item_lines_sql($item_type, $item_id)
{
    $item_id = (int) $item_id;

    if ((string) $item_type === 'product') {
        $products = "(order_items.product_id = '" . $item_id . "')";
    } elseif ((string) $item_type === 'product_group') {
        $products = "(order_items.product_id IN (SELECT products_groups_xref.product FROM products_groups_xref
            WHERE products_groups_xref.product_group = '" . $item_id . "'))";
    } else {
        return '';
    }

    return $products . " AND (order_items.saved_for_later = 0)";
}

/**
 * What a reader may do about reviewing an item, from what is known of them.
 *
 * @param bool $signed_in     whether the visitor is signed in
 * @param int  $bought        how many bought orders of theirs hold the item
 * @param int  $free_order_id one of them that no review of the item names yet, 0 when none
 * @return string '' (may review), 'sign_in', 'not_bought' or 'reviewed'
 */
function pg_review_refusal($signed_in, $bought, $free_order_id)
{
    if (!$signed_in) {
        return 'sign_in';
    }

    if ((int) $bought <= 0) {
        return 'not_bought';
    }

    return ((int) $free_order_id > 0) ? '' : 'reviewed';
}

/**
 * Whether this person may review the item now, and the order that lets them.
 *
 * The order is the newest of theirs that holds the item, is bought (see
 * pg_review_bought_sql()) and that no review of the item names yet. An order
 * whose lines of the item were all returned and refunded is no purchase
 * (pg_review_order_item_stands_sql()): a review written from it would hide at
 * once, so it opens none. A counter sale is its buyer's purchase, never the
 * cashier's who rang it up (pg_order_rights_orders_sql()).
 *
 * @param int        $user_id   the signed-in person, 0 for a visitor
 * @param string     $item_type comments.item_type
 * @param int|string $item_id   comments.item_id
 * @return array refusal (see pg_review_refusal()), order_id, reviewed (whether
 *               a review of the item names one of those orders already,
 *               published or not; a later order still opens the next one)
 */
function pg_review_eligibility($user_id, $item_type, $item_id)
{
    $user_id = (int) $user_id;
    $lines = pg_review_item_lines_sql($item_type, $item_id);

    if (($user_id <= 0) || ($lines === '')) {
        return array('refusal' => pg_review_refusal($user_id > 0, 0, 0), 'order_id' => 0, 'reviewed' => false);
    }

    $orders = db_items(
        "SELECT
            orders.id,
            (SELECT COUNT(*) FROM comments
                WHERE (comments.verified_order_id = orders.id)
                    AND (comments.item_type = '" . e((string) $item_type) . "')
                    AND (comments.item_id = '" . (int) $item_id . "')) AS reviews
        FROM orders
        WHERE
            " . pg_order_rights_orders_sql($user_id) . "
            AND " . pg_review_bought_sql() . "
            AND " . pg_review_order_item_stands_sql($item_type, $item_id, pg_review_returns_ready()) . "
        ORDER BY orders.order_date DESC, orders.id DESC");

    $free = 0;
    $reviewed = false;

    foreach ((array) $orders as $order) {
        if ((int) $order['reviews'] > 0) {
            $reviewed = true;
        } elseif ($free === 0) {
            $free = (int) $order['id'];
        }
    }

    return array('refusal' => pg_review_refusal(true, count((array) $orders), $free), 'order_id' => $free, 'reviewed' => $reviewed);
}

/**
 * The sentence a reader is told when they may not review the item.
 *
 * @param string $refusal see pg_review_refusal()
 * @return string '' when they may
 */
function pg_review_refusal_message($refusal)
{
    switch ((string) $refusal) {
        case 'sign_in':
            return lang('Sign in with the account you ordered with to review this product.');
        case 'not_bought':
            return lang('Only customers who bought this product can review it.');
        case 'reviewed':
            return lang('You have already reviewed this product. You can review it again after your next order of it.');
    }

    return '';
}

/**
 * Are the returns tables there for pg_review_purchase_stands_sql() to read?
 *
 * @return bool
 */
function pg_review_returns_ready()
{
    return function_exists('pg_returns_ready') && pg_returns_ready();
}

/**
 * The SQL of how much of an order_items line its refunds gave back, by
 * refunded returns and by lines on the order screen
 * (pg_order_line_given_back_sql()).
 *
 * @param bool $returns whether the returns tables exist (pg_review_returns_ready())
 * @return string '' when nothing records a refund of a line
 */
function pg_review_refunded_quantity_sql($returns)
{
    return pg_order_line_given_back_sql('order_items', (bool) $returns);
}

/**
 * The SQL condition an orders row meets while its purchase of the item
 * stands: it holds a bought line of the item (pg_review_item_lines_sql())
 * whose quantity no refund, of a return or by lines, gave back in whole. The
 * review form asks it, as pg_review_purchase_stands_sql() hides a review whose
 * purchase fell away.
 *
 * @param string     $item_type 'product' or 'product_group'
 * @param int|string $item_id
 * @param bool       $returns   whether the returns tables exist (pg_review_returns_ready())
 * @return string '' for any other item type
 */
function pg_review_order_item_stands_sql($item_type, $item_id, $returns)
{
    $lines = pg_review_item_lines_sql($item_type, $item_id);

    if ($lines === '') {
        return '';
    }

    $refunded = pg_review_refunded_quantity_sql($returns);
    $kept = ($refunded !== '') ? " AND (order_items.quantity > " . $refunded . ")" : '';

    return "EXISTS (SELECT 1 FROM order_items WHERE (order_items.order_id = orders.id) AND " . $lines . $kept . ")";
}

/**
 * The SQL condition a comment meets while it is a verified review whose
 * purchase still stands. Its order (comments.verified_order_id) is bought
 * (pg_review_bought_sql()): a cancelled order hides the review until it is
 * restored. A deleted order counts as bought, so deleting an order wipes no
 * review history. The reviewed item's lines on that order must also hold a
 * quantity no refund, of a return or by lines, gave back
 * (pg_review_refunded_quantity_sql()). An order with no line of the item left
 * is not hidden for it. The row itself stays and Comment Moderation lists it.
 *
 * @param bool $returns whether the returns tables exist (pg_review_returns_ready())
 * @return string
 */
function pg_review_purchase_stands_sql($returns)
{
    $refunded = pg_review_refunded_quantity_sql($returns);

    $lines = "(order_items.order_id = orders.id)
                AND (order_items.saved_for_later = 0)
                AND (((comments.item_type = 'product') AND (order_items.product_id = comments.item_id))
                    OR ((comments.item_type = 'product_group') AND (order_items.product_id IN (SELECT products_groups_xref.product FROM products_groups_xref
                        WHERE products_groups_xref.product_group = comments.item_id))))";

    $kept = '';

    if ($refunded !== '') {
        $kept = "
            AND (NOT EXISTS (SELECT 1 FROM order_items WHERE " . $lines . " AND (order_items.quantity > 0))
                OR EXISTS (SELECT 1 FROM order_items WHERE " . $lines . "
                    AND (order_items.quantity > " . $refunded . ")))";
    }

    return "(comments.verified_order_id > 0)
        AND (NOT EXISTS (SELECT 1 FROM orders WHERE orders.id = comments.verified_order_id)
            OR EXISTS (SELECT 1 FROM orders WHERE (orders.id = comments.verified_order_id)
                AND " . pg_review_bought_sql() . $kept . "))";
}

/**
 * The SQL condition of the comments a product's rating counts: published,
 * from a verified purchase that still stands, with one to five stars. One
 * purchase opens one review, so each of a buyer's reviews counts
 * (pg_comment_ratings_sql() without its one-each rule).
 *
 * @param bool|null $returns whether the returns tables exist; null asks
 * @return string
 */
function pg_review_rating_sql($returns = null)
{
    if ($returns === null) {
        $returns = pg_review_returns_ready();
    }

    return "(comments.item_type = 'product')
        AND (comments.published = '1')
        AND " . pg_review_purchase_stands_sql($returns) . "
        AND (comments.rating BETWEEN 1 AND 5)";
}

/**
 * After an order was cancelled, restored or refunded: the rating of every
 * product on it, whose reviews of that order hide or come back.
 *
 * @param int $order_id
 * @return void
 */
function pg_review_refresh_order($order_id)
{
    if (((int) $order_id <= 0) || !pg_reviews_ready()) {
        return;
    }

    $ids = array();

    foreach (db_items("SELECT DISTINCT product_id FROM order_items WHERE order_id = '" . (int) $order_id . "'") as $row) {
        $ids[] = (int) $row['product_id'];
    }

    pg_review_refresh_products($ids);
}

/**
 * What follows for reviews and surveys once units of an order were refunded,
 * by a return or by lines on the order screen: a product whose whole ordered
 * quantity went back loses that order's review from its rating
 * (pg_review_purchase_stands_sql()). With nothing of the order left with the
 * customer no purchase stands, so the review request and the delivery survey
 * still waiting are cancelled, as a cancellation cancels them
 * (process_order_cancellation()). When the refund took the last pre-ordered
 * units an order still waited for, the review request they held starts.
 * Asked once the refund is recorded.
 *
 * @param int $order_id
 * @return void
 */
function pg_review_order_refunded($order_id)
{
    pg_review_refresh_order($order_id);

    // Refunded units also give a pre-order's place back; a refund a job or a
    // payment service brings has no signed-in user.
    pg_page_cache_mark_dirty();

    if (pg_return_order_fully_refunded($order_id)) {
        pg_review_request_cancel($order_id);
        pg_feedback_cancel_record('order', $order_id);

    // No later shipment is left to start the request that waited for them.
    } elseif (pg_review_preorder_given_back($order_id)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_state_mails.php');
        pg_order_state_review_on_payment($order_id);
    }
}

/**
 * Works out the rating of these products again from their reviews.
 *
 * @param int|int[] $product_ids
 * @return void
 */
function pg_review_refresh_products($product_ids)
{
    if (!pg_reviews_ready()) {
        return;
    }

    $ids = array();

    foreach ((array) $product_ids as $product_id) {
        if ((int) $product_id > 0) {
            $ids[(int) $product_id] = (int) $product_id;
        }
    }

    foreach (array_chunk(array_values($ids), 500) as $chunk) {
        $list = implode(',', $chunk);

        db("UPDATE products
            LEFT JOIN (
                " . pg_comment_ratings_sql(pg_review_rating_sql() . " AND (comments.item_id IN (" . $list . "))", false) . "
            ) AS rated ON rated.item_id = products.id
            SET
                products.rating_avg = ROUND(COALESCE(rated.average, 0), 2),
                products.rating_count = COALESCE(rated.number, 0)
            WHERE products.id IN (" . $list . ")");
    }
}

/**
 * After a comment was written, published, held back, changed or removed: the
 * rating of the product it is about. A comment on anything else changes no
 * rating.
 *
 * @param string     $item_type comments.item_type
 * @param int|string $item_id   comments.item_id
 * @return void
 */
function pg_review_comment_changed($item_type, $item_id)
{
    if (((string) $item_type === 'product') && ((int) $item_id > 0)) {
        pg_review_refresh_products(array((int) $item_id));
    }
}

/**
 * Works out the rating of every product again, writing only the rows that
 * differ: one statement over the catalogue.
 *
 * @return int the products whose rating changed
 */
function pg_review_refresh_all()
{
    if (!pg_reviews_ready()) {
        return 0;
    }

    db("UPDATE products
        LEFT JOIN (
            " . pg_comment_ratings_sql(pg_review_rating_sql(), false) . "
        ) AS rated ON rated.item_id = products.id
        SET
            products.rating_avg = ROUND(COALESCE(rated.average, 0), 2),
            products.rating_count = COALESCE(rated.number, 0)
        WHERE
            (products.rating_count <> COALESCE(rated.number, 0))
            OR (products.rating_avg <> ROUND(COALESCE(rated.average, 0), 2))");

    return max(0, (int) mysqli_affected_rows(db::$con));
}

/**
 * Where the time of the last full pass is kept. A small file under data/temp:
 * swept with the rest of it, the next tick just runs the pass again.
 *
 * @return string
 */
function pg_review_refresh_state_path()
{
    return PG_FUNCTIONS_DIR . '/data/temp/review_ratings_refreshed.txt';
}

/**
 * Whether the daily pass of pg_review_refresh_all() is due.
 *
 * @param int $last when it last ran, 0 for never
 * @param int $now
 * @return bool
 */
function pg_review_refresh_due($last, $now)
{
    return ((int) $now - (int) $last) >= 86400;
}

/**
 * The general job's daily pass: the rating of every product from its reviews.
 * A tick between passes reads one small file.
 *
 * @return int the products whose rating changed
 */
function pg_review_refresh_daily()
{
    if (!pg_reviews_ready()) {
        return 0;
    }

    $path = pg_review_refresh_state_path();
    $last = is_file($path) ? (int) @file_get_contents($path) : 0;

    if (!pg_review_refresh_due($last, time())) {
        return 0;
    }

    @file_put_contents($path, (string) time(), LOCK_EX);

    return pg_review_refresh_all();
}

/**
 * schema.org AggregateRating for a product, from the rating its row keeps, or
 * null when it has no verified review with stars: a rating is never written
 * without real reviews behind it.
 *
 * @param float|string $average products.rating_avg
 * @param int|string   $count   products.rating_count
 * @return array|null
 */
function pg_review_aggregate_jsonld($average, $count)
{
    $count = (int) $count;
    $average = round((float) $average, 2);

    if (($count <= 0) || ($average < 1) || ($average > 5)) {
        return null;
    }

    return array(
        '@type'       => 'AggregateRating',
        'ratingValue' => $average,
        'reviewCount' => $count,
        'bestRating'  => 5,
        'worstRating' => 1,
    );
}

/**
 * Whether the store's reply columns (11.0.14) are there.
 *
 * @return bool
 */
function pg_review_replies_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = function_exists('pg_schema_has')
            && pg_schema_has('comments', 'seller_reply')
            && pg_schema_has('comments', 'seller_reply_at');
    }

    return $ready;
}

/**
 * The store's reply as it is kept: trimmed, at most 5000 characters.
 *
 * @param string|null $reply
 * @return string
 */
function pg_review_reply_text($reply)
{
    return mb_substr(trim((string) $reply), 0, 5000);
}

/**
 * When the store's reply was written, after a save of the moderation screen:
 * a new or changed reply now, an unchanged one when it was first written, and
 * none once the reply is taken away.
 *
 * @param string|null $old_reply   comments.seller_reply before the save
 * @param string      $new_reply   what is kept now (pg_review_reply_text())
 * @param int|string  $old_time    comments.seller_reply_at before the save
 * @param int         $now
 * @return int
 */
function pg_review_reply_time($old_reply, $new_reply, $old_time, $now)
{
    $new_reply = (string) $new_reply;

    if ($new_reply === '') {
        return 0;
    }

    if (($new_reply === pg_review_reply_text($old_reply)) && ((int) $old_time > 0)) {
        return (int) $old_time;
    }

    return (int) $now;
}

/**
 * The store's reply under a review, in the comment list of the page.
 *
 * @param string $reply     comments.seller_reply
 * @param string $when      when it was written, as get_relative_time() prints it
 *                          (a <time> element; '' for none)
 * @param bool   $bootstrap whether the page draws its comments in Bootstrap's markup
 * @return string '' when there is no reply
 */
function pg_review_reply_html($reply, $when, $bootstrap)
{
    $reply = trim((string) $reply);

    if ($reply === '') {
        return '';
    }

    $heading = h(lang('Reply from the store'));
    $text = convert_text_to_html($reply);

    if ($bootstrap) {
        return '<div class="software_seller_reply border-start border-3 ps-3 mt-3">'
            . '<div class="small fw-semibold">' . $heading
            . (((string) $when !== '') ? ' <span class="fw-normal text-body-secondary">' . $when . '</span>' : '') . '</div>'
            . '<div class="message mt-1">' . $text . '</div>'
            . '</div>';
    }

    return '<div class="software_seller_reply" style="margin-top: 1em; padding-inline-start: 1em; border-inline-start: 3px solid #ccc">'
        . '<div class="seller_reply_heading" style="font-weight: bold">' . $heading
        . (((string) $when !== '') ? ' <span class="date_and_time" style="font-weight: normal">' . $when . '</span>' : '') . '</div>'
        . '<div class="message">' . $text . '</div>'
        . '</div>';
}

/**
 * The AggregateRating of one product, for its Product markup.
 *
 * @param int|string $product_id
 * @return array|null
 */
function pg_review_product_aggregate_jsonld($product_id)
{
    if (((int) $product_id <= 0) || !pg_reviews_ready()) {
        return null;
    }

    $row = db_item("SELECT rating_avg, rating_count FROM products WHERE id = '" . (int) $product_id . "'");

    if (!is_array($row)) {
        return null;
    }

    return pg_review_aggregate_jsonld($row['rating_avg'], $row['rating_count']);
}

// Photo reviews (2026.11.0, 11.0.57; decided in #2426 and #2818).
//
// A review takes one file, as any comment does (comments.file_id), but only
// while the site setting is on (config.review_photos, REVIEW_PHOTOS, off by
// default) and only an image. The page's own attachment switch
// (comments_allow_file_attachments) is not asked on a review thread; every
// other thread keeps it. Files already attached stay.

/**
 * The file name endings a review photo may have.
 *
 * @return array
 */
function pg_review_photo_extensions()
{
    return array('jpg', 'jpeg', 'png', 'gif', 'webp');
}

/**
 * Whether a file name ends like a review photo. Pure.
 *
 * @param mixed $file_name
 * @return bool
 */
function pg_comment_file_is_image($file_name)
{
    if (!is_scalar($file_name)) {
        return false;
    }

    $dot = strrpos((string) $file_name, '.');

    return ($dot !== false) && in_array(strtolower(substr((string) $file_name, $dot + 1)), pg_review_photo_extensions(), true);
}

/**
 * Whether the photo review setting is on (REVIEW_PHOTOS, false before the
 * column exists).
 *
 * @return bool
 */
function pg_review_photos_on()
{
    return defined('REVIEW_PHOTOS') && (REVIEW_PHOTOS === true);
}

/**
 * Whether a thread's comment form takes a file. Pure: a review thread
 * ($review, pg_review_gate_applies()) by the site setting ($photos_on)
 * alone, any other thread by the page's switch ($page_switch).
 *
 * @param bool $page_switch
 * @param bool $review
 * @param bool $photos_on
 * @return bool
 */
function pg_comment_attachments_allowed($page_switch, $review, $photos_on)
{
    return $review ? (bool) $photos_on : (bool) $page_switch;
}

/**
 * Whether an uploaded file may be a review photo: an image name ending
 * (pg_comment_file_is_image()) and content PHP reads as one of those image
 * types, so a renamed file is refused. Pure but for reading $tmp_path.
 *
 * @param mixed $file_name the name the visitor's browser sent
 * @param mixed $tmp_path  the uploaded file
 * @return bool
 */
function pg_review_photo_ok($file_name, $tmp_path)
{
    if (!pg_comment_file_is_image($file_name) || !is_string($tmp_path) || ($tmp_path === '') || !is_file($tmp_path)) {
        return false;
    }

    $info = @getimagesize($tmp_path);
    $types = array(IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF);

    if (defined('IMAGETYPE_WEBP')) {
        $types[] = IMAGETYPE_WEBP;
    }

    return is_array($info) && isset($info[2]) && in_array($info[2], $types, true);
}

/**
 * A comment's photo as a thumbnail that opens the photo as it was sent, for
 * the classic comments block and Comment Moderation. The picture is the
 * photo's smaller copy, twice as wide as it is drawn at most (get_file.php
 * ?w=, behind the photo's own access check). '' for a file that is no image.
 *
 * @param mixed  $file_name files.name
 * @param int    $size      the most pixels it is drawn wide and high
 * @param string $link      classes of the link
 * @param string $style     style of the picture
 * @param int    $copy      the copy's width, one of pg_image_derivative_widths()
 * @return string
 */
function pg_comment_image_thumbnail_html($file_name, $size = 160, $link = 'software_attachment_image d-inline-block', $style = '', $copy = 480)
{
    if (!pg_comment_file_is_image($file_name)) {
        return '';
    }

    $url = h(OUTPUT_PATH . encode_url_path((string) $file_name));

    return '<a class="' . h($link) . '" href="' . $url . '" target="_blank" rel="noopener">'
        . '<img src="' . $url . '?w=' . (int) $copy . '" alt="' . h(lang('Photo')) . '" loading="lazy" class="img-thumbnail" style="'
        . h(($style !== '') ? $style : 'max-width: ' . (int) $size . 'px; max-height: ' . (int) $size . 'px') . '">'
        . '</a>';
}

// The review request e-mail.
//
// When an order ships, update_order() starts the auto campaigns of the
// 'order_review_request' action for it: an e-mail that asks the customer to
// review what they bought, with a link to each item's review form. It goes
// only where a review could be written - an order placed with an account
// (the form asks the reader to sign in with it) and bought by the same rule
// the form checks - and only once per order, whatever came of the first one.
// What the buyer already reviewed is left out, at the start and again when the
// e-mail is sent, and a subscription's renewals ask only while no order of it did.
// Cancelling the order cancels a request that has not been sent yet.
//
// Comment Moderation lists verified purchases, or everything else, apart.

/**
 * The address of an item's review form: the item on the page products open
 * on, at the form's anchor.
 *
 * @param string $base_url     the site's address, e.g. https://example.com/
 * @param string $detail_page  the page products open on (page.page_name)
 * @param string $address_name products.address_name or product_groups.address_name
 * @return string '' when there is no page or no address to link to
 */
function pg_review_request_url($base_url, $detail_page, $address_name)
{
    $detail_page = (string) $detail_page;
    $address_name = trim((string) $address_name);

    if (($detail_page === '') || ($address_name === '')) {
        return '';
    }

    return rtrim((string) $base_url, '/') . '/' . encode_url_path($detail_page) . '/' . encode_url_path($address_name) . '#software_add_comment';
}

/**
 * The items of a review request with the address of their review form, in the
 * language held: the names translated, the page in the language's directory.
 *
 * @param array  $targets     pg_review_request_targets()
 * @param string $detail_page the page products open on (page.page_name)
 * @return array list of array('name' => ..., 'url' => ...)
 */
function pg_review_request_links($targets, $detail_page)
{
    // PATH, not OUTPUT_PATH: the fields are escaped for the e-mail's format
    // when they are filled in, and plain text takes the address as it is.
    $base_url = URL_SCHEME . HOSTNAME_SETTING . PATH;

    if (pg_auto_campaign_translated()) {
        $base_url .= pg_tr_prefix(pg_tr_language());
    }

    $links = array();

    foreach ((array) $targets as $target) {
        $url = pg_review_request_url($base_url, $detail_page, $target['address_name']);

        if ($url !== '') {
            $links[] = array('name' => pg_tr_data_text($target['name']), 'url' => $url);
        }
    }

    return $links;
}

/**
 * The mail-merge fields of the review request: ^^order_number^^,
 * ^^review_url^^ (the first item's review form) and ^^review_links^^ (one
 * line per item: its name and the address of its form).
 *
 * @param string|int $order_number
 * @param array      $targets list of array('name' => ..., 'url' => ...); one
 *                            without an address is left out
 * @return array the fields for create_auto_email_campaigns()
 */
function pg_review_request_fields($order_number, $targets)
{
    $first_url = '';
    $lines = array();

    foreach ((array) $targets as $target) {
        $url = isset($target['url']) ? (string) $target['url'] : '';

        if ($url === '') {
            continue;
        }

        if ($first_url === '') {
            $first_url = $url;
        }

        $name = isset($target['name']) ? trim((string) $target['name']) : '';
        $lines[] = ($name !== '') ? $name . ': ' . $url : $url;
    }

    return array(
        array('name' => 'order_number', 'data' => (string) $order_number),
        array('name' => 'review_url', 'data' => $first_url),
        array('name' => 'review_links', 'data' => implode("\n", $lines)),
    );
}

/**
 * What to ask a review of, from an order's bought lines as
 * pg_review_request_targets() reads them: the group of options that sells
 * the product (where the page takes its reviews), or else the product. Each
 * item is asked about once. An item whose page cannot be opened is left out:
 * one without an address, and a product taken off sale that no group sells.
 * A donation is never asked about: nobody reviews the money they gave.
 *
 * @param array|null $rows product_id, product_name, product_short_description,
 *                         product_address_name, product_enabled,
 *                         product_selection_type, group_id,
 *                         group_name, group_short_description, group_address_name
 * @return array list of array('item_type', 'item_id', 'name', 'address_name')
 */
function pg_review_request_targets_from_rows($rows)
{
    $targets = array();

    foreach ((array) $rows as $row) {
        if ((string) ($row['product_selection_type'] ?? '') === 'donation') {
            continue;
        }

        if ((int) $row['group_id'] > 0) {
            $item_type = 'product_group';
            $item_id = (int) $row['group_id'];
            $name = (string) $row['group_short_description'];
            $fallback_name = (string) $row['group_name'];
            $address_name = trim((string) $row['group_address_name']);
        } else {
            if ((string) $row['product_enabled'] !== '1') {
                continue;
            }

            $item_type = 'product';
            $item_id = (int) $row['product_id'];
            $name = (string) $row['product_short_description'];
            $fallback_name = (string) $row['product_name'];
            $address_name = trim((string) $row['product_address_name']);
        }

        $key = $item_type . ':' . $item_id;

        if (($item_id <= 0) || ($address_name === '') || isset($targets[$key])) {
            continue;
        }

        // The name shoppers know an item by: products.name is the SKU.
        $targets[$key] = array(
            'item_type'    => $item_type,
            'item_id'      => $item_id,
            'name'         => (trim($name) !== '') ? $name : $fallback_name,
            'address_name' => $address_name,
        );
    }

    return array_values($targets);
}

/**
 * What to ask a review of for an order: the items of its bought lines (a
 * line saved for later was not bought, one whose every unit was refunded is
 * no purchase any more, a place on a date that was called off was never taken;
 * what is still to come was not had yet, pg_review_line_not_had()),
 * in the order they were added. A product sold in more
 * than one group of options is reviewed on the oldest of them (the lowest
 * id).
 *
 * @param int $order_id
 * @return array see pg_review_request_targets_from_rows()
 */
function pg_review_request_targets($order_id)
{
    $order_id = (int) $order_id;

    if ($order_id <= 0) {
        return array();
    }

    $refunded = pg_review_refunded_quantity_sql(pg_review_returns_ready());

    // The groups of options are looked up for this order's products only,
    // in one statement with the lines.
    $rows = db_items(
        "SELECT
            order_items.id,
            order_items.product_id,
            order_items.calendar_event_id,
            order_items.recurrence_number,
            products.name AS product_name,
            " . pg_order_line_title_sql() . " AS product_short_description,
            products.address_name AS product_address_name,
            products.enabled AS product_enabled,
            products.selection_type AS product_selection_type,
            product_groups.id AS group_id,
            product_groups.name AS group_name,
            product_groups.short_description AS group_short_description,
            product_groups.address_name AS group_address_name
        FROM order_items
        INNER JOIN products ON products.id = order_items.product_id
        LEFT JOIN (
            SELECT products_groups_xref.product, MIN(product_groups.id) AS id
            FROM products_groups_xref
            INNER JOIN product_groups ON product_groups.id = products_groups_xref.product_group
            WHERE
                (product_groups.display_type = 'select')
                AND (product_groups.enabled = '1')
                AND (products_groups_xref.product IN (SELECT order_items.product_id FROM order_items WHERE order_items.order_id = '" . $order_id . "'))
            GROUP BY products_groups_xref.product
        ) AS select_groups ON select_groups.product = order_items.product_id
        LEFT JOIN product_groups ON product_groups.id = select_groups.id
        WHERE
            (order_items.order_id = '" . $order_id . "')
            AND (order_items.product_id > 0)" . pg_order_item_active_sql() . (($refunded !== '') ? "
            AND (order_items.quantity > " . $refunded . ")" : '') . "
        ORDER BY order_items.id ASC");

    $waiting = $rows ? pg_review_preorder_waiting($order_id) : array();

    return pg_review_request_targets_from_rows(array_filter((array) $rows, function ($row) use ($waiting) {
        return !pg_review_line_not_had($row, $waiting);
    }));
}

/**
 * Whether the buyer has not had what an order line sold: a place on a date
 * that was called off or is still to come, or a pre-order that is not out.
 *
 * @param array $line    id, calendar_event_id and recurrence_number of order_items
 * @param array $waiting pg_review_preorder_waiting() of the order
 * @return bool
 */
function pg_review_line_not_had(array $line, array $waiting)
{
    return isset($waiting[(int) $line['id']]) || pg_review_line_date_gone($line) || pg_review_line_date_to_come($line);
}

/**
 * The lines of an order sold on pre-order that are not recorded as sent in
 * full. The units are pg_units_to_send()'s, read without the parcels of the
 * address: a number typed for the goods that went first says nothing about a
 * line that waits.
 *
 * @param int $order_id
 * @return array order_items.id => waits (bool, the product is not out yet),
 *               event (bool, a place on an event's date), to_send (units),
 *               refunded (units given back before they were sent)
 */
function pg_review_preorder_units($order_id)
{
    $order_id = (int) $order_id;

    if (($order_id <= 0) || !pg_preorder_address_ready()) {
        return array();
    }

    $lines = array();

    foreach ((array) db_items(
        "SELECT
            order_items.id,
            order_items.quantity,
            order_items.shipped_quantity,
            order_items.show_shipped_quantity,
            order_items.calendar_event_id,
            orders.type,
            " . pg_preorder_line_waits_sql(pg_preorder_today()) . " AS waits
        FROM order_items
        INNER JOIN orders ON orders.id = order_items.order_id
        INNER JOIN products ON products.id = order_items.product_id
        WHERE
            (order_items.order_id = '" . $order_id . "')
            AND (order_items.preorder_date IS NOT NULL)
            AND (order_items.shipped_quantity < order_items.quantity)" . pg_order_item_active_sql()) as $line) {
        $lines[(int) $line['id']] = $line;
    }

    if (!$lines) {
        return array();
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');

    $refunds = pg_orders_units_refunded(array($order_id))[$order_id] ?? array();
    $now = time();
    $out = array();

    foreach ($lines as $id => $line) {
        // Read as an order placed now: how old it is decides nothing here.
        $units = pg_units_to_send(array('type' => $line['type'], 'order_date' => $now), array($line + ($refunds[$id] ?? array())), $now, 1)[$id];
        $out[$id] = array(
            'waits'    => (bool) $line['waits'],
            'event'    => (int) $line['calendar_event_id'] > 0,
            'to_send'  => $units['to_send'],
            'refunded' => $units['refunded'],
        );
    }

    return $out;
}

/**
 * The lines of pg_review_preorder_units() whose product is not out yet and
 * that still have units to send.
 *
 * @param int $order_id
 * @return array the same shape
 */
function pg_review_preorder_waiting($order_id)
{
    return array_filter(pg_review_preorder_units($order_id), function ($line) {
        return $line['waits'] && ($line['to_send'] > 0);
    });
}

/**
 * Whether pre-ordered units of an order were refunded before they were sent
 * and none is left to send: no shipment will bring them any more.
 *
 * @param int $order_id
 * @return bool
 */
function pg_review_preorder_given_back($order_id)
{
    $lines = pg_review_preorder_units($order_id);

    return (array_sum(array_column($lines, 'refunded')) > 0) && (array_sum(array_column($lines, 'to_send')) === 0);
}

/**
 * Whether an address holds goods sold on pre-order whose day lies after its
 * first parcel left. A parcel sent long after that one may be the one that
 * brings them, not a repaired piece (pg_shipment_later_read()).
 *
 * @param int $ship_to_id
 * @return bool
 */
function pg_review_preorder_after_parcel($ship_to_id)
{
    if (((int) $ship_to_id <= 0) || !pg_preorder_address_ready()) {
        return false;
    }

    $day = (string) db_value(
        "SELECT MAX(" . pg_preorder_line_day_sql() . ")
        FROM order_items
        INNER JOIN products ON products.id = order_items.product_id
        WHERE
            (order_items.ship_to_id = '" . (int) $ship_to_id . "')
            AND (order_items.preorder_date IS NOT NULL)" . pg_order_item_active_sql());

    if ($day === '') {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_later.php');

    $times = array_filter(array_map('pg_shipment_later_left', pg_shipment_later_parcels($ship_to_id)));

    return $times && (date('Y-m-d', min($times)) < substr($day, 0, 10));
}

/**
 * Whether an order line is a place on an event's date that has not begun.
 *
 * @param array $line calendar_event_id and recurrence_number of order_items
 * @return bool
 */
function pg_review_line_date_to_come(array $line)
{
    if ((int) ($line['calendar_event_id'] ?? 0) <= 0) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/customer_order_cancel.php');

    return (int) pg_customer_order_cancel_event((int) $line['calendar_event_id'], (int) $line['recurrence_number'], time())['begins'] > time();
}

/**
 * Whether an order line is a place on an event's date that no longer takes
 * place: the trip never sailed, so there is nothing to review.
 *
 * @param array $line calendar_event_id and recurrence_number of order_items
 * @return bool
 */
function pg_review_line_date_gone(array $line)
{
    if ((int) ($line['calendar_event_id'] ?? 0) <= 0) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_changed.php');

    return pg_calendar_event_date_gone_now((int) $line['calendar_event_id'], (int) $line['recurrence_number']);
}

/**
 * The items of pg_review_request_targets() the order's buyer has not reviewed
 * yet, as the product page knows it (pg_review_eligibility()): the account
 * the order's rights belong to, so a counter sale's buyer, not its cashier.
 *
 * @param int   $order_id
 * @param array $targets pg_review_request_targets()
 * @return array the same shape
 */
function pg_review_request_targets_left($order_id, $targets)
{
    if (!$targets) {
        return array();
    }

    $order = db_item("SELECT id, user_id FROM orders WHERE id = '" . (int) $order_id . "'");
    $user_id = is_array($order) ? pg_order_rights_user_id($order) : 0;

    return array_values(array_filter($targets, function ($target) use ($user_id) {
        return !pg_review_eligibility($user_id, $target['item_type'], $target['item_id'])['reviewed'];
    }));
}

/**
 * Whether the order is a subscription's renewal and another order of that
 * subscription (its first one or another renewal) has a review request that
 * was sent or still waits. A cancelled request asked nobody.
 *
 * @param int $order_id
 * @return bool
 */
function pg_review_request_subscription_asked($order_id)
{
    $order_id = (int) $order_id;

    if (!pg_subscriptions_ready()) {
        return false;
    }

    $renewals = "SELECT subscription_id FROM subscription_events WHERE (kind = 'renewed') AND (order_id = '" . $order_id . "')";
    $orders = array();

    foreach (array(
        "SELECT order_id FROM subscriptions WHERE id IN (" . $renewals . ")",
        "SELECT order_id FROM subscription_events WHERE (kind = 'renewed') AND (subscription_id IN (" . $renewals . "))",
    ) as $sql) {
        foreach ((array) db_items($sql) as $row) {
            $orders[] = (int) $row['order_id'];
        }
    }

    $orders = array_diff(array_unique($orders), array(0, $order_id));

    return $orders && (bool) db_value(
        "SELECT 1 FROM email_campaigns
        WHERE
            (action = 'order_review_request')
            AND (status <> 'cancelled')
            AND (order_id IN (" . implode(', ', $orders) . "))
        LIMIT 1");
}

/**
 * Cancels a review request about to be sent when its customer has reviewed
 * everything it asks about since it was made, or when all of it was refunded,
 * is off sale by now, was for a date that was called off or is still to come
 * (a visit moved to a later day).
 * One whose products were deleted is not decided here.
 *
 * @param int $campaign_id
 * @param int $order_id
 * @return bool whether nothing was left to ask
 */
function pg_review_request_close_reviewed($campaign_id, $order_id)
{
    $targets = pg_review_request_targets($order_id);
    $waiting = $targets ? array() : pg_review_preorder_waiting($order_id);
    $refunded = pg_review_refunded_quantity_sql(pg_review_returns_ready());

    if ($targets) {
        if (pg_review_request_targets_left($order_id, $targets)) {
            return false;
        }

    // No item is also what a failed read looks like, so the product off sale
    // or refunded, or what was not had, is asked for by name.
    } elseif (!array_filter((array) db_items(
        "SELECT order_items.id, order_items.calendar_event_id, order_items.recurrence_number
        FROM order_items
        INNER JOIN products ON products.id = order_items.product_id
        WHERE
            (order_items.order_id = '" . (int) $order_id . "')" . pg_order_item_active_sql()), function ($line) use ($waiting) {
            return pg_review_line_not_had($line, $waiting);
        }) && !db_value(
        "SELECT 1
        FROM order_items
        INNER JOIN products ON products.id = order_items.product_id
        WHERE
            (order_items.order_id = '" . (int) $order_id . "')
            AND ((products.enabled = '0')" . (($refunded !== '') ? " OR (order_items.quantity <= " . $refunded . ")" : '') . ")" . pg_order_item_active_sql() . "
        LIMIT 1")) {
        return false;
    }

    db(
        "UPDATE email_campaigns
        SET
            status = 'cancelled',
            last_modified_user_id = '" . (defined('USER_ID') ? (int) USER_ID : 0) . "',
            last_modified_timestamp = '" . time() . "'
        WHERE
            (id = '" . (int) $campaign_id . "')
            AND (status = 'ready')");

    return true;
}

/**
 * The campaign job's pass over the review requests it is about to send, in
 * the order it takes them: pg_review_request_close_reviewed() on each until
 * as many as one run sends are left.
 *
 * @param int $number recipients of one run
 * @return void
 */
function pg_review_requests_close_reviewed($number)
{
    if (!pg_reviews_ready()) {
        return;
    }

    $kept = 0;

    $campaigns = (array) db_items(
        "SELECT email_campaigns.id, email_campaigns.order_id
        FROM email_campaigns
        WHERE
            (email_campaigns.action = 'order_review_request')
            AND (email_campaigns.status = 'ready')
            AND (email_campaigns.start_time <= NOW())
            AND (email_campaigns.order_id > 0)
            AND EXISTS (
                SELECT 1 FROM email_recipients
                WHERE (email_recipients.email_campaign_id = email_campaigns.id)
                AND (email_recipients.complete = '0')" . (pg_email_retry_ready() ? " AND (email_recipients.claimed_at = 0) AND (email_recipients.next_attempt_at <= UNIX_TIMESTAMP())" : '') . ")
        ORDER BY email_campaigns.start_time, email_campaigns.id");

    foreach ($campaigns as $campaign) {
        if ($kept >= (int) $number) {
            break;
        }

        if (!pg_review_request_close_reviewed($campaign['id'], $campaign['order_id'])) {
            $kept++;
        }
    }
}

/**
 * The name of the lock that keeps two saves of one order from both passing
 * the once-per-order check of its review request. GET_LOCK names belong to
 * the whole database server, so the name carries the database.
 *
 * @param int $order_id
 * @return string
 */
function pg_review_request_lock_name($order_id)
{
    $database = defined('DB_DATABASE') ? DB_DATABASE . '@' . (defined('DB_HOST') ? DB_HOST : '') : (string) db_value("SELECT DATABASE()");

    return 'pg_review_request_' . md5($database) . '_' . (int) $order_id;
}

/**
 * Starts the review request e-mail of an order that has just shipped.
 *
 * Nothing is started for an order placed without an account or not bought
 * (pg_review_bought_sql()), for one that already has a review request in any
 * state (sent, waiting or cancelled), or when no item of it has a review form
 * to link to that its buyer has not reviewed yet
 * (pg_review_request_targets_left()). A subscription's renewal asks only
 * while no other order of the subscription did
 * (pg_review_request_subscription_asked()). While a line sold on pre-order
 * waits for its day and has units to send nothing is started either: the
 * request goes out once, so the shipment that brings the line starts it, about
 * everything. A place on an event's date holds nothing. A shipment while no
 * profile of the action is enabled starts nothing, so a later shipment of the
 * same order may still start it once one is. An order that never ships (downloads, services) gets no
 * request.
 *
 * The check for an earlier request and the start run under a lock of the
 * order: two saves of one order at once (parallel shipment posts, a retried
 * call) would otherwise both find none and both start one.
 *
 * The flows that wait for a due review start with it
 * (pg_order_review_due_event()), once an order.
 *
 * @param int  $order_id
 * @param bool $flows_alone asks the flows and not the campaign profiles
 *                          (pg_order_review_due_for_flows_alone())
 * @return bool whether the request was asked for
 */
function pg_review_request_start($order_id, $flows_alone = false)
{
    $order_id = (int) $order_id;

    if (($order_id <= 0) || !pg_reviews_ready()) {
        return false;
    }

    $order = db_item(
        "SELECT
            orders.id,
            orders.order_number,
            orders.user_id,
            orders.contact_id,
            orders.billing_email_address
        FROM orders
        WHERE
            (orders.id = '" . $order_id . "')
            AND (orders.user_id > 0)
            AND " . pg_review_bought_sql());

    if (!is_array($order)) {
        return false;
    }

    $detail_page = function_exists('pg_sw_catalog_detail_page_name') ? (string) pg_sw_catalog_detail_page_name(0) : '';

    if ($detail_page === '') {
        return false;
    }

    foreach (pg_review_preorder_waiting($order_id) as $line) {
        if (!$line['event']) {
            return false;
        }
    }

    $targets = pg_review_request_targets_left($order_id, pg_review_request_targets($order_id));

    if (!pg_review_request_links($targets, $detail_page) || pg_review_request_subscription_asked($order_id)) {
        return false;
    }

    $lock = pg_review_request_lock_name($order_id);

    if ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 5)") !== 1) {
        return false;
    }

    try {
        $requested = db_value(
            "SELECT 1 FROM email_campaigns
            WHERE
                (email_campaigns.action = 'order_review_request')
                AND (email_campaigns.order_id = '" . $order_id . "')
            LIMIT 1");

        if ($requested) {
            return false;
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_flow_starts.php');
        pg_order_review_due_event($order_id, $order['order_number']);

        if ($flows_alone) {
            return true;
        }

        create_auto_email_campaigns(array(
            'action'        => 'order_review_request',
            'order_id'      => $order_id,
            'contact_id'    => $order['contact_id'],
            'record'        => array('orders', $order_id),
            'email_address' => $order['billing_email_address'],
            'fields'        => function () use ($order, $targets, $detail_page) {
                return pg_review_request_fields($order['order_number'], pg_review_request_links($targets, $detail_page));
            },
            'data'          => array(
                'order_id'       => $order_id,
                'review_targets' => $targets,
            ),
        ));

        return true;
    } finally {
        db_value("SELECT RELEASE_LOCK('" . e($lock) . "')");
    }
}

/**
 * Cancels the review request of an order that has not been sent yet (ready or
 * paused): the order was cancelled, and the review form would tell its
 * customer the order was not bought. The cancelled row stays, so the order
 * gets no new request, not even once it is restored (once per order).
 *
 * @param int $order_id
 * @return void
 */
function pg_review_request_cancel($order_id)
{
    $order_id = (int) $order_id;

    if ($order_id <= 0) {
        return;
    }

    db(
        "UPDATE email_campaigns
        SET
            email_campaigns.status = 'cancelled',
            email_campaigns.last_modified_user_id = '" . (defined('USER_ID') ? (int) USER_ID : 0) . "',
            email_campaigns.last_modified_timestamp = UNIX_TIMESTAMP()
        WHERE
            (email_campaigns.action = 'order_review_request')
            AND
            (
                (email_campaigns.status = 'ready')
                OR (email_campaigns.status = 'paused')
            )
            AND (email_campaigns.order_id = '" . $order_id . "')");
}

/**
 * What product.review.created carries: the comment, what it reviews, its
 * stars, whether it is a verified purchase and whether it is published,
 * held for moderation (pending) or scheduled, the states GET /comments
 * names.
 *
 * @param int        $comment_id
 * @param string     $item_type             'product' or 'product_group'
 * @param int        $item_id
 * @param int        $rating                0 for none
 * @param int        $verified_order_id     0 for none
 * @param string|int $published             comments.published
 * @param string     $publish_date_and_time comments.publish_date_and_time
 * @return array
 */
function pg_review_created_event($comment_id, $item_type, $item_id, $rating, $verified_order_id, $published, $publish_date_and_time)
{
    $scheduled = ((string) $publish_date_and_time !== '') && (strpos((string) $publish_date_and_time, '0000-00-00') !== 0);

    return array(
        'id'        => (int) $comment_id,
        'item_type' => (string) $item_type,
        'item_id'   => (int) $item_id,
        'rating'    => ((int) $rating > 0) ? (int) $rating : null,
        'verified'  => ((int) $verified_order_id > 0),
        'status'    => ((string) $published === '1') ? 'published' : ($scheduled ? 'scheduled' : 'pending'),
    );
}

/**
 * The SQL condition of Comment Moderation's verified filter.
 *
 * @param string    $verified 'yes' (verified purchases whose purchase still
 *                            stands, pg_review_purchase_stands_sql()), 'no'
 *                            (comments that are no verified purchase)
 * @param bool|null $returns  whether the returns tables exist; null asks
 * @return string '' for all comments, and for anything but the two choices
 */
function pg_review_verified_filter_sql($verified, $returns = null)
{
    if (!is_string($verified)) {
        return '';
    }

    switch ($verified) {
        case 'yes':
            return pg_review_purchase_stands_sql(($returns === null) ? pg_review_returns_ready() : (bool) $returns);
        case 'no':
            return 'comments.verified_order_id = 0';
    }

    return '';
}

/**
 * The columns past the classic list that a comment copied with its page
 * (duplicate_page_f.php) keeps, as column => value. Pure.
 *
 * The store's answer under a review (once 11.0.14's reply columns are there)
 * and the comment's kind with the question an answer answers (11.0.148),
 * answer_of mapped to the copy of that question as parent_id is
 * (pg_comment_copy_parent_id()). verified_order_id is left out on purpose:
 * a product's rating counts verified reviews over every page
 * (pg_review_rating_sql()), so a copy marked verified would count twice.
 *
 * @param mixed $comment         the original row (SELECT *)
 * @param mixed $copied          array(original comment id => id of its copy)
 * @param bool  $replies_ready   pg_review_replies_ready()
 * @param bool  $questions_ready pg_product_questions_ready()
 * @return array column => value (null for SQL NULL)
 */
function pg_comment_copy_columns($comment, $copied, $replies_ready, $questions_ready)
{
    if (!is_array($comment)) {
        return array();
    }

    $columns = array();

    if ($replies_ready) {
        $reply = isset($comment['seller_reply']) && is_scalar($comment['seller_reply']) ? (string) $comment['seller_reply'] : null;

        $columns['seller_reply'] = $reply;
        $columns['seller_reply_at'] = isset($comment['seller_reply_at']) && is_scalar($comment['seller_reply_at']) ? max(0, (int) $comment['seller_reply_at']) : 0;
    }

    if ($questions_ready) {
        $kind = isset($comment['kind']) && is_scalar($comment['kind']) ? (string) $comment['kind'] : '';

        $columns['kind'] = in_array($kind, array('comment', 'question', 'answer'), true) ? $kind : 'comment';
        $columns['answer_of'] = ($columns['kind'] === 'answer')
            ? pg_comment_copy_parent_id(isset($comment['answer_of']) ? $comment['answer_of'] : 0, $copied)
            : 0;
    }

    // The copy was announced when the original was
    // (includes/fn/comment_announce.php). The row has the column once the
    // upgrade has added it.
    if (array_key_exists('announced_timestamp', $comment)) {
        $columns['announced_timestamp'] = pg_comment_announce_copy_stamp($comment);
    }

    return $columns;
}
