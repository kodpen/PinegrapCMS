<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The cancelled orders and the subscriptions of the classic My Account page:
 * one block each for the built-in layout and for a site's own layout file
 * from before the block, under which get_my_account.php prints it.
 *
 * Loaded by get_my_account.php and the built-in layout, not by functions.php.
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
 * The heading and the table of the cancelled orders, scrolling inside its
 * own box on a phone.
 *
 * @param array $orders $canceled_orders of get_my_account(): order_number,
 *                      order_date, total_info (HTML), view_url
 * @return string HTML, '' without an order
 */
function pg_my_account_cancelled_block($orders)
{
    if (!$orders) {
        return '';
    }

    $rows = '';

    foreach (array_values($orders) as $key => $order) {
        $view = '';

        if ($order['view_url']) {
            $view = '<a href="' . h($order['view_url']) . '" class="software_button_small_secondary" style="margin: 0 .5em .5em 0">' . h(lang('View')) . '</a>';
        }

        $rows .=
            '<tr class="row_' . (($key + 1) % 2) . '">
                <td style="vertical-align: top">' . h($order['order_number']) . '</td>
                <td style="vertical-align: top">' . get_relative_time(array('timestamp' => $order['order_date'])) . '</td>
                <td style="text-align: right; vertical-align: top">' . $order['total_info'] . '</td>
                <td style="text-align: center; vertical-align: top">' . $view . '</td>
            </tr>';
    }

    return
        '<div class="canceled_orders">
            <div class="heading" style="margin-bottom: 7px">' . h(lang('Cancelled Orders')) . '</div>
            <div class="data" style="padding-left: 20px; margin-bottom: 15px; overflow-x: auto">
                <table style="width: 100%">
                    <tr>
                        <th style="text-align: left">' . h(lang('Order Number')) . '</th>
                        <th style="text-align: left">' . h(lang('Date & Time')) . '</th>
                        <th style="text-align: right">' . h(lang('Total')) . '</th>
                        <th style="text-align: left">&nbsp;</th>
                    </tr>
                    ' . $rows . '
                </table>
            </div>
        </div>';
}

/**
 * The block for the end of a page drawn by a site's own layout file, which
 * is never written to. A file that names $canceled_orders, in a comment
 * too, has decided about them itself. Pure but for the block's words.
 *
 * @param array  $orders the cancelled orders
 * @param string $source the layout file's text, '' for a shipped layout
 * @param bool   $email  the page is drawn as an e-mail
 * @return string HTML, '' when nothing is added
 */
function pg_my_account_cancelled_under($orders, $source, $email)
{
    if (!$orders || $email || ($source === '') || (strpos($source, '$canceled_orders') !== false)) {
        return '';
    }

    return pg_my_account_cancelled_block($orders);
}

/**
 * The few Bootstrap 5 rules the subscriptions section stands on, for a
 * classic page whose theme has another Bootstrap or none: without them its
 * words and amounts run together.
 *
 * @return string a style element
 */
function pg_my_account_subscriptions_style()
{
    $rules = array(
        '.list-group-item' => 'padding: .75rem 1rem',
        '.list-group-item + .list-group-item' => 'border-top: 1px solid rgba(128, 128, 128, .35)',
        '.d-flex' => 'display: flex',
        '.flex-wrap' => 'flex-wrap: wrap',
        '.justify-content-between' => 'justify-content: space-between',
        '.gap-2' => 'gap: .5rem',
        '.mt-2' => 'margin-top: .5rem',
        '.me-2' => 'margin-right: .5rem',
        '.fw-semibold' => 'font-weight: 600',
        'form' => 'margin-bottom: 0',
        '.btn' => 'margin: 0',
        '.visually-hidden' => 'position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0, 0, 0, 0); white-space: nowrap',
    );
    $css = '';

    foreach ($rules as $selector => $rule) {
        $css .= '.pg-sw-subscriptions ' . $selector . ' { ' . $rule . ' } ';
    }

    return '<style>' . trim($css) . '</style>';
}

/**
 * The block for the end of a page drawn by a site's own layout file. A file
 * that names $subscriptions_html, in a comment too, has decided about them
 * itself. Pure but for the block's words.
 *
 * @param string $html   $subscriptions_html of get_my_account()
 * @param string $source the layout file's text, '' for a shipped layout
 * @return string HTML, '' when nothing is added
 */
function pg_my_account_subscriptions_under($html, $source)
{
    if (($html === '') || ($source === '') || (strpos($source, '$subscriptions_html') !== false)) {
        return '';
    }

    return '<div class="subscriptions" style="margin: 2em 0"><h2>' . h(lang('My Subscriptions')) . '</h2>' . $html . '</div>';
}

/**
 * The text of the page's own layout file, '' when a shipped layout draws
 * the page (the choice render_layout() makes).
 *
 * @param int $page_id
 * @return string
 */
function pg_my_account_own_layout_source($page_id)
{
    if (!$page_id || (get_layout_type($page_id) === 'system')) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/layouts.php');

    $modified = db_value("SELECT layout_modified FROM page WHERE page_id = '" . e($page_id) . "'");
    $file = pg_layout_own_file(LAYOUT_DIRECTORY_PATH, $page_id, $modified, pg_hosted());

    return ($file !== '') ? (string) file_get_contents($file) : '';
}
