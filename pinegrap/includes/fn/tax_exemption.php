<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Whether a contact buys without tax: one question, asked for the place the
 * tax is taken in and the day of the sale. The checkout's half of it follows:
 * the tax-exempt box of an open order stands on the buyer's certificates
 * where the contact has one that holds today, and then exempts the lines
 * taxed in its place alone.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The settings text of "Only for customers with a certificate": '1' on.
define('PG_TAX_EXEMPT_NEEDS_CERTIFICATE', 'ecommerce_tax_exempt_needs_certificate');

/**
 * Whether the shop offers sales without tax to exempt buyers: the Commerce
 * settings Tax and Allow tax-exempt, the pair that draws the checkout's box.
 *
 * @return bool
 */
function pg_tax_exempt_offered()
{
    return pg_tax_exempt_box(
        1,
        defined('ECOMMERCE_TAX') && ECOMMERCE_TAX,
        defined('ECOMMERCE_TAX_EXEMPT') && ECOMMERCE_TAX_EXEMPT
    ) === 1;
}

/**
 * Whether a sale without tax is for customers with a certificate only.
 *
 * @return bool
 */
function pg_tax_exempt_needs_certificate()
{
    return function_exists('pg_config_text') && (pg_config_text(PG_TAX_EXEMPT_NEEDS_CERTIFICATE) === '1');
}

/**
 * Whether a certificate holds in this country and state on this day. One
 * without a country holds everywhere, one with a country and no state in the
 * whole country. The last day itself still counts; no last day (NULL) is no
 * end. Pure.
 *
 * @param array  $row     country, state and valid_until of contact_tax_exemptions
 * @param string $country ISO code of the place the tax is taken in
 * @param string $state   its state code, '' where it has none or none is known
 * @param string $day     Y-m-d in the site's time zone; anything else holds nothing
 * @return bool
 */
function pg_tax_exemption_holds(array $row, $country, $state, $day)
{
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', (string) $day) !== 1) {
        return false;
    }

    // Both are Y-m-d, so the text compares as the day does.
    if (($row['valid_until'] !== null) && ((string) $row['valid_until'] < (string) $day)) {
        return false;
    }

    $its_country = trim((string) $row['country']);
    $its_state = trim((string) $row['state']);

    if ($its_country === '') {
        return true;
    }

    if (strcasecmp($its_country, trim((string) $country)) !== 0) {
        return false;
    }

    return ($its_state === '') || (strcasecmp($its_state, trim((string) $state)) === 0);
}

/**
 * Whether one of these certificates holds in this country and state on this
 * day. Pure.
 *
 * @param array  $rows    pg_contact_tax_exemptions()
 * @param string $country
 * @param string $state
 * @param string $day     Y-m-d in the site's time zone
 * @return bool
 */
function pg_tax_exemptions_hold(array $rows, $country, $state, $day)
{
    foreach ($rows as $row) {
        if (pg_tax_exemption_holds($row, $country, $state, $day)) {
            return true;
        }
    }

    return false;
}

/**
 * A contact's certificates. The table is read here alone.
 *
 * @param int $contact_id 0 for none
 * @return array rows: country, state, valid_until; empty without the table
 */
function pg_contact_tax_exemptions($contact_id)
{
    if (((int) $contact_id <= 0) || !pg_schema_has('contact_tax_exemptions', 'valid_until')) {
        return array();
    }

    $rows = db_items("SELECT country, state, valid_until FROM contact_tax_exemptions WHERE contact_id = '" . (int) $contact_id . "'");

    return is_array($rows) ? $rows : array();
}

/**
 * Whether this contact is exempt from the tax of this country and state on
 * this day. What the box or the switch says goes first: no is no, and yes is
 * enough unless the shop keeps such sales to customers with a certificate.
 * Then, and where nobody was asked, a certificate on the contact that holds
 * there and then answers; without one nobody is exempt by themselves. Never
 * while the shop does not offer it.
 *
 * @param int       $contact_id the buyer's contact, 0 for none
 * @param string    $country    ISO code of the place the tax is taken in
 * @param string    $state      its state code, '' for none
 * @param string    $day        Y-m-d in the site's time zone
 * @param bool|null $switched   the box or the switch, null where nobody was asked
 * @param bool|null $offered    null asks pg_tax_exempt_offered()
 * @return bool
 */
function pg_contact_tax_exempt($contact_id, $country, $state, $day, $switched = null, $offered = null)
{
    if (!(($offered === null) ? pg_tax_exempt_offered() : $offered)) {
        return false;
    }

    if (($switched !== null) && (!$switched || !pg_tax_exempt_needs_certificate())) {
        return (bool) $switched;
    }

    return pg_tax_exemptions_hold(pg_contact_tax_exemptions($contact_id), $country, $state, $day);
}

/**
 * The contact whose certificates an open order stands on: the signed-in
 * customer's. A guest has none, whatever e-mail address they type, and
 * neither has staff seeing the page as a customer. An order that is being
 * paid, or that is not this visit's, is asked by its own account.
 *
 * @param int $order_id
 * @return int 0 for none
 */
function pg_checkout_exempt_contact($order_id)
{
    if ((int) ($_SESSION['ecommerce']['order_id'] ?? 0) === (int) $order_id) {
        if (!empty($_SESSION['software']['ghost'])) {
            return 0;
        }

        $viewer = pg_preview_as_viewer();

        if ($viewer['signed_in'] || $viewer['preview'] || !pg_cart_tax_waits()) {
            return $viewer['signed_in'] ? (int) $viewer['contact_id'] : 0;
        }
    }

    return (int) db_value("SELECT user.user_contact
        FROM orders
        INNER JOIN user ON user.user_id = orders.user_id
        WHERE (orders.id = '" . (int) $order_id . "') AND (orders.user_id > 0)");
}

/**
 * What this visit's order knows of its tax-exempt box: who answered it and
 * by what. Kept in the session with the cart.
 *
 * @param int        $order_id
 * @param array|null $mark contact_id, by ('certificate', 'hand' or 'no'), day (the last one the
 *                         certificates were asked for) and box (false: the page draws none);
 *                         an empty array forgets it, null only reads
 * @return array|null null for none
 */
function pg_checkout_exempt_mark($order_id, $mark = null)
{
    if ($mark !== null) {
        unset($_SESSION['ecommerce']['tax_exempt_box']);

        if ($mark) {
            $_SESSION['ecommerce']['tax_exempt_box'] = array('order_id' => (int) $order_id) + $mark;
        }
    }

    $kept = $_SESSION['ecommerce']['tax_exempt_box'] ?? null;

    return (is_array($kept) && ((int) $kept['order_id'] === (int) $order_id)) ? $kept : null;
}

/**
 * What decides an open order's tax-exempt box today. An order that is being
 * paid keeps the day it was sent to the payment with.
 *
 * @param int $order_id
 * @return array contact_id; needs: pg_tax_exempt_needs_certificate(); rows: the contact's
 *               certificates; live: those whose last day is not over, whatever their place;
 *               day; mark: pg_checkout_exempt_mark()
 */
function pg_checkout_exemption($order_id)
{
    $contact_id = pg_checkout_exempt_contact($order_id);
    $mark = pg_checkout_exempt_mark($order_id);
    $day = (!empty($mark['day']) && pg_cart_tax_waits()) ? (string) $mark['day'] : date('Y-m-d');
    $rows = pg_contact_tax_exemptions($contact_id);

    return array(
        'contact_id' => $contact_id,
        'needs' => pg_tax_exempt_needs_certificate(),
        'rows' => $rows,
        'live' => array_values(array_filter($rows, function ($row) use ($day) {
            return pg_tax_exemption_holds(array('country' => '') + $row, '', '', $day);
        })),
        'day' => $day,
        'mark' => $mark,
    );
}

/**
 * The certificates an exempt order's lines stand on, null where the box alone
 * exempts the whole order: ticked by hand, in a shop open to everybody, by a
 * buyer without a certificate that is valid today. A box a certificate had
 * ticked does not become such a one the day after its last. Pure.
 *
 * @param array $exemption pg_checkout_exemption()
 * @return array|null
 */
function pg_checkout_exempt_rows(array $exemption)
{
    $by_hand = ($exemption['mark'] !== null) ? ($exemption['mark']['by'] !== 'certificate') : !$exemption['rows'];

    return ($exemption['live'] || $exemption['needs'] || !$by_hand) ? $exemption['live'] : null;
}

/**
 * The places an open order's exemption is asked by, for pg_tax_mode_at().
 *
 * @param string $mode     pg_vat_order_tax_mode()
 * @param int    $order_id
 * @return array|null rows and day; null where the mode is the whole order's
 */
function pg_checkout_exempt_places($mode, $order_id)
{
    if (($mode !== 'exempt') || !pg_tax_exempt_offered()) {
        return null;
    }

    $exemption = pg_checkout_exemption($order_id);
    $rows = pg_checkout_exempt_rows($exemption);

    return ($rows === null) ? null : array('rows' => $rows, 'day' => $exemption['day']);
}

/**
 * How the tax of a line taxed in this place is taken: the order's own mode,
 * and 'taxed' where its exemption stands on certificates and none of them
 * holds there. Pure.
 *
 * @param string     $mode    pg_vat_order_tax_mode()
 * @param array|null $places  pg_checkout_exempt_places()
 * @param string     $country
 * @param string     $state
 * @return string
 */
function pg_tax_mode_at($mode, $places, $country, $state)
{
    return (($places === null) || pg_tax_exemptions_hold($places['rows'], $country, $state, $places['day'])) ? $mode : 'taxed';
}

/**
 * The places an open order's lines are taxed in, as far as they are known:
 * each recipient's address, and the billing address for lines without one.
 *
 * @param int        $order_id
 * @param array|null $form     the addresses a checkout form shows, taken instead of the stored
 *                             ones (pg_express_order_tax_addresses())
 * @param int        $contact_id whose address stands in while the order has no billing country
 * @return array list of [country, state]
 */
function pg_checkout_tax_places($order_id, $form = null, $contact_id = 0)
{
    $places = array();

    foreach ((array) db_items("SELECT DISTINCT order_items.ship_to_id, ship_tos.country, ship_tos.state
        FROM order_items
        LEFT JOIN ship_tos ON ship_tos.id = order_items.ship_to_id
        WHERE order_items.order_id = '" . (int) $order_id . "'" . pg_order_item_active_sql()) as $line) {
        if ((int) $line['ship_to_id'] > 0) {
            $place = $form['ship_tos'][(int) $line['ship_to_id']] ?? $line;
        } else {
            $place = $form['billing'] ?? db_item("SELECT billing_country AS country, billing_state AS state FROM orders WHERE id = '" . (int) $order_id . "'");

            if ((trim((string) ($place['country'] ?? '')) === '') && ((int) $contact_id > 0)) {
                $place = db_item("SELECT business_country AS country, business_state AS state FROM contacts WHERE id = '" . (int) $contact_id . "'");
            }
        }

        if (trim((string) ($place['country'] ?? '')) !== '') {
            $places[] = array((string) $place['country'], (string) ($place['state'] ?? ''));
        }
    }

    return $places;
}

/**
 * Whether one of these certificates holds in one of these places. Pure.
 *
 * @param array  $rows
 * @param string $day
 * @param array  $places pg_checkout_tax_places()
 * @return bool
 */
function pg_tax_exemptions_reach(array $rows, $day, array $places)
{
    foreach ($places as $place) {
        if (pg_tax_exemptions_hold($rows, $place[0], $place[1], $day)) {
            return true;
        }
    }

    return false;
}

/**
 * Writes the box of an open order. Drawing a page is no form of the visit's:
 * an order somebody else is paying keeps the one its payment began with.
 *
 * @param int $order_id
 * @param int $exempt 1 or 0
 * @return bool
 */
function pg_checkout_exempt_write($order_id, $exempt)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_under_payment.php');

    return pg_order_under_payment_bill((int) $order_id, function () use ($order_id, $exempt) {
        db_q("UPDATE orders SET tax_exempt = ? WHERE id = ? AND status = 'incomplete'", array((int) $exempt, (int) $order_id));
    });
}

/**
 * Opens the tax-exempt box of an order for a checkout page, before the page
 * takes the order's tax: ticked for a customer with a certificate that holds
 * where the order goes, until they answered it themselves; taken off again
 * once nothing stands behind it.
 *
 * @param int        $order_id 0 before anything is in the cart
 * @param array|null $form     as in pg_checkout_tax_places()
 * @param bool       $write    false for a preview, which changes no order
 * @return array|null shown: the box is offered; ticked: '1' or ''; changed: this call moved it;
 *                    exemption: pg_checkout_exemption(). Null while the shop offers no box at all
 */
function pg_checkout_exempt_open($order_id, $form = null, $write = true)
{
    if (!pg_tax_exempt_offered()) {
        return null;
    }

    $order_id = (int) $order_id;
    $exemption = pg_checkout_exemption($order_id);
    $mark = $exemption['mark'];
    $order = ($order_id > 0) ? db_item("SELECT tax_exempt FROM orders WHERE id = '" . $order_id . "' AND status = 'incomplete'") : null;
    $open = array('shown' => !$exemption['needs'] || $exemption['live'], 'ticked' => '', 'changed' => false, 'exemption' => $exemption);
    $open['shown'] = (bool) $open['shown'];

    if (!is_array($order)) {
        return $open;
    }

    $order['vat_id'] = pg_vat_order_id($order_id);
    $open['ticked'] = pg_tax_exempt_box_start($order);

    if (!$write || (trim($order['vat_id']) !== '')) {
        return $open;
    }

    if (($open['ticked'] === '1') && (pg_checkout_exempt_rows($exemption) === array())) {
        if (pg_checkout_exempt_write($order_id, 0)) {
            pg_checkout_exempt_mark($order_id, array());
            $open['ticked'] = '';
            $open['changed'] = true;
        }
    } elseif (($open['ticked'] === '') && $exemption['live']
        && (($mark === null) || ((int) $mark['contact_id'] !== $exemption['contact_id']))) {
        $places = pg_checkout_tax_places($order_id, $form, $exemption['contact_id']);

        // An address nobody has typed yet decides nothing: its lines are
        // taxed or not by the place it turns out to be.
        if ((!$places || pg_tax_exemptions_reach($exemption['live'], $exemption['day'], $places)) && pg_checkout_exempt_write($order_id, 1)) {
            pg_checkout_exempt_mark($order_id, array('contact_id' => $exemption['contact_id'], 'by' => 'certificate', 'day' => $exemption['day'], 'box' => true));
            $open['ticked'] = '1';
            $open['changed'] = true;
        }
    }

    return $open;
}

/**
 * Keeps whether the page that was drawn has the box. A customer who was not
 * asked is exempt by the certificate alone.
 *
 * @param int  $order_id
 * @param bool $drawn
 * @return void
 */
function pg_checkout_exempt_drawn($order_id, $drawn)
{
    $mark = pg_checkout_exempt_mark($order_id);

    if ($mark !== null) {
        pg_checkout_exempt_mark($order_id, array('box' => (bool) $drawn) + $mark);
    }
}

/**
 * The posted tax-exempt box as the order takes it: refused where the shop
 * does not offer it, or keeps it to customers with a certificate and this one
 * has none that is valid today.
 *
 * @param mixed      $posted
 * @param string|int $order_id
 * @return int 1 or 0
 */
function pg_checkout_exempt_posted($posted, $order_id)
{
    if (!pg_tax_exempt_offered()) {
        return 0;
    }

    $order_id = (int) $order_id;
    $exemption = pg_checkout_exemption($order_id);
    $mark = $exemption['mark'];
    $by_certificate = ($mark !== null) && ($mark['by'] === 'certificate');
    $answer = array('contact_id' => $exemption['contact_id'], 'day' => $exemption['day'], 'box' => true);

    if (empty($posted)) {
        if ($by_certificate && (($mark['box'] ?? true) === false) && $exemption['live']) {
            return 1;
        }

        // No box, no answer.
        pg_checkout_exempt_mark($order_id, (!$exemption['needs'] || $exemption['live']) ? array('by' => 'no') + $answer : array());

        return 0;
    }

    if ($exemption['live']) {
        pg_checkout_exempt_mark($order_id, array('by' => 'certificate') + $answer);

        return 1;
    }

    // Ticked by a certificate that ran out since: pg_checkout_exempt_settle()
    // takes it off and says so; until then its lines are taxed.
    if ($by_certificate) {
        return 1;
    }

    if ($exemption['needs']) {
        return 0;
    }

    pg_checkout_exempt_mark($order_id, array('by' => 'hand') + $answer);

    return 1;
}

/**
 * Takes the exemption off an open order before its tax is taken for the last
 * time, when nothing stands behind it any more or no line goes where a
 * certificate holds. An order that is being paid stays as it is.
 *
 * @param string|int $order_id
 * @return string the notice for the customer, '' for none; plain text
 */
function pg_checkout_exempt_settle($order_id)
{
    $order_id = (int) $order_id;

    if (($order_id <= 0) || !pg_tax_exempt_offered() || pg_cart_tax_waits()) {
        return '';
    }

    $order = db_item("SELECT tax_exempt FROM orders WHERE id = '" . $order_id . "' AND status = 'incomplete'");

    if (!is_array($order) || empty($order['tax_exempt']) || (trim(pg_vat_order_id($order_id)) !== '')) {
        return '';
    }

    $exemption = pg_checkout_exemption($order_id);
    $rows = pg_checkout_exempt_rows($exemption);

    if ($rows === null) {
        return '';
    }

    $places = $rows ? pg_checkout_tax_places($order_id) : array();

    if ($rows && (!$places || pg_tax_exemptions_reach($rows, $exemption['day'], $places))) {
        pg_checkout_exempt_mark($order_id, array('contact_id' => $exemption['contact_id'], 'by' => 'certificate', 'day' => $exemption['day'])
            + (array) $exemption['mark'] + array('box' => true));

        return '';
    }

    if (!pg_checkout_exempt_write($order_id, 0)) {
        return '';
    }

    pg_checkout_exempt_mark($order_id, array());

    return $rows
        ? lang('Tax was added to your order: your tax exemption certificate does not hold where it goes.')
        : lang('Tax was added to your order: your account has no tax exemption certificate that is valid today.');
}

/**
 * Whether an order sold tax-exempt has taxed lines too: a certificate exempts
 * the lines of its place alone.
 *
 * @param int $order_id
 * @return bool
 */
function pg_order_exempt_in_part($order_id)
{
    return ((int) $order_id > 0) && ((int) db_value("SELECT COUNT(*)
        FROM orders
        INNER JOIN order_items ON order_items.order_id = orders.id
        WHERE (orders.id = '" . (int) $order_id . "') AND (orders.tax_exempt = 1) AND (order_items.tax_total > 0)" . pg_order_item_active_sql()) > 0);
}

/**
 * What the pages and papers of such an order say beside "Tax-Exempt".
 *
 * @return string plain text
 */
function pg_order_exempt_in_part_note()
{
    return lang('Without tax only where the tax exemption certificate holds; the other items are taxed.');
}

/**
 * An order's row as one of its lines was sold: taxed for a line that was
 * charged tax beside the exempt ones. A renewal follows its own line. Pure.
 *
 * @param array|null $order     tax_exempt, and vat_id when read
 * @param mixed      $tax_total order_items.tax_total of the line
 * @return array|null
 */
function pg_tax_exempt_line_order($order, $tax_total)
{
    return (is_array($order) && ((int) $tax_total > 0) && (pg_vat_order_tax_mode($order['tax_exempt'] ?? '', (string) ($order['vat_id'] ?? '')) === 'exempt'))
        ? array('tax_exempt' => '0') + $order
        : $order;
}
