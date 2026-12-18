<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Dashboard widget 16 - Current Site Exchange Rates.
 *
 * Loaded and called by includes/dashboard/widgets.php; see that file for the
 * contract every widget follows.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_DASHBOARD_WIDGETS')) {
    exit;
}

// pg_currency_list_inverse_decimals(): the decimals of one unit in the base.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/currency_list_edit.php');

function pg_dashboard_widget_16($request, $user)
{
    $output_rows = '';
    // if e-commerce is enabled and the user has access to manage e-commerce
    if ((ECOMMERCE == true) && (($user['role'] < 3) || ($user['manage_ecommerce'] == true))) {

        $currencies = pg_dashboard_currencies();

        if (!empty($currencies)) {
            // if there is at least one result to display  
            foreach ($currencies as $currency) {

                // No send_to: edit_currency.php always returns to the
                // currency list, and REQUEST_URL here is api.php, which
                // draws this card.
                $output_link_url = 'edit_currency.php?id=' . (int) $currency['id'];
                if ($currency['base'] != 1) {
                    $inverse = ((float) $currency['exchange_rate'] > 0) ? 1 / (float) $currency['exchange_rate'] : 0.0;
                    $rate_display = ($inverse > 0) ? pg_format_number($inverse, pg_currency_list_inverse_decimals($inverse)) : '-';
                    $output_rows .= pg_widget_row(array(
                        'href'  => $output_link_url,
                        'badge' => $currency['symbol'],
                        'name'  => h($currency['code']) . ' &mdash; ' . h(pg_currency_label($currency['name'])),
                        'aside' => pg_format_number((float) $currency['exchange_rate'], pg_store_currency_rate_shown_decimals($currency['exchange_rate'])),
                        'meta'  => '1 ' . $currency['symbol'] . ' = ' . $rate_display . ' ' . BASE_CURRENCY_SYMBOL,
                    ));
                }
            }
        }

        // The base currency is never listed, so a site with only its
        // base currency printed no row at all.
        if ($output_rows === '') {
            $output_rows = pg_widget_empty('bi-currency-exchange', lang('No other currencies are set up.'));
        }

        $output_data = '
            <div class="card-body p-0 overflow-x-hidden overflow-y-auto">
                <div class="pg-list">' . $output_rows . '</div>
            </div>';

        //return success json output
        $response = array(
            'status' => 'success',
            'message' => 'Action Success',
            'data' => $output_data,
        );
        return $response;
    } else {
        $response = array(
            'status' => 'error',
            'message' => 'Access denied'
        );
        return $response;
    }
}

/**
 * The store's currencies, base first, at most 20, with who changed each
 * last. Shared by this card and the new dashboard's Exchange rates card.
 *
 * @return array[] currency rows
 */
function pg_dashboard_currencies()
{
    $currencies = array();

    // get all of the currency information. Join user_id with username
    $query = "SELECT
        currencies.id,
        currencies.name,
        currencies.base,
        currencies.code,
        currencies.symbol,
        currencies.exchange_rate,
        currencies.created_user_id,
        currencies.created_timestamp,
        currencies.last_modified_user_id,
        currencies.last_modified_timestamp,
        last_modified_user.user_username as last_modified_username
    FROM currencies
    LEFT JOIN user as last_modified_user ON currencies.last_modified_user_id = last_modified_user.user_id
    ORDER BY base DESC,name DESC,currencies.id DESC LIMIT 20";

    $result = mysqli_query(db::$con, $query) or output_error('Query failed.');
    while ($row = mysqli_fetch_assoc($result)) {
        $currencies[] = $row;
    }

    return $currencies;
}
