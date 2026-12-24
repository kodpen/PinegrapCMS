<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The door to the receipt a paid order writes by itself: asked where an order
 * becomes paid (pg_order_paid_steps(), the end of a checkout that took the
 * money). Loads the ERP only when the module and the automatic receipts are
 * on; what is written is decided in includes/erp/auto_receipt_writer.php.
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
 * Write the receipt of an order just paid, when the shop has it written by
 * itself. Called after pg_erp_auto_invoice(), so an invoice the payment
 * issues is there to be closed.
 *
 * Runs at the end of the request at a checkout, whose page is answered first,
 * and inside an open ERP transaction: the payment recorded there may bring
 * its own receipt, or be rolled back.
 *
 * Nothing it does stops the caller or refuses the payment.
 *
 * @param int  $order_id
 * @param bool $after_response run once the response is out
 * @return array|null erp_auto_receipt_for_order()'s answer when it ran now
 */
function pg_order_auto_receipt($order_id, $after_response = false)
{
    $order_id = (int) $order_id;

    if (($order_id <= 0) || !defined('ERP_ENABLED') || !ERP_ENABLED
        || (pg_config_text('erp_auto_receipts') !== '1') || pg_order_auto_receipt_held()) {
        return null;
    }

    if ($after_response || (function_exists('erp_tx_depth') && (erp_tx_depth() > 0))) {
        pg_order_auto_receipt_defer($order_id);

        return null;
    }

    return pg_order_auto_receipt_run($order_id);
}

/**
 * Whether a person's run records the receipts now: the till that person chose
 * wins, so no receipt is written by itself meanwhile.
 *
 * @param bool|null $held true or false to set it, null to read
 * @return bool what it was before the call
 */
function pg_order_auto_receipt_held($held = null)
{
    static $state = false;

    $was = $state;

    if ($held !== null) {
        $state = (bool) $held;
    }

    return $was;
}

/**
 * pg_order_auto_receipt() at the end of the request.
 *
 * The first shutdown function only registers the second, which therefore runs
 * after every one registered during the request: the automatic invoice, asked
 * for after the checkout's receipt, is issued first.
 *
 * @param int $order_id
 * @return void
 */
function pg_order_auto_receipt_defer($order_id)
{
    static $queue = array();

    if (empty($queue)) {
        register_shutdown_function(function () use (&$queue) {
            register_shutdown_function(function () use (&$queue) {
                $order_ids = array_keys($queue);
                $queue = array();

                if (session_status() === PHP_SESSION_ACTIVE) {
                    session_write_close();
                }

                if (function_exists('fastcgi_finish_request')) {
                    fastcgi_finish_request();
                }

                // A host can disable it, and PHP 8 then has no such function.
                if (function_exists('ignore_user_abort')) {
                    @ignore_user_abort(true);
                }

                foreach ($order_ids as $order_id) {
                    pg_order_auto_receipt_run($order_id);
                }
            });
        });
    }

    $queue[(int) $order_id] = true;
}

/**
 * Load the ERP and write the receipt, catching anything that goes wrong on
 * the way: the payment is recorded already and stays so.
 *
 * Refused inside an open ERP transaction: at the end of a request that can
 * only be one a failure left open.
 *
 * @param int $order_id
 * @return array|null
 */
function pg_order_auto_receipt_run($order_id)
{
    try {
        require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

        if (erp_tx_depth() > 0) {
            return null;
        }

        // A checkout runs in the buyer's language; the receipt and the log
        // are read by the shop.
        return pg_staff_lang(function () use ($order_id) {
            return erp_auto_receipt_for_order((int) $order_id);
        });
    } catch (Throwable $error) {
        if (function_exists('erp_tx_depth') && (erp_tx_depth() > 0)) {
            erp_tx_rollback();
        }

        if (function_exists('pg_error_write') && function_exists('pg_error_entry')) {
            pg_error_write(pg_error_entry(
                'error',
                get_class($error),
                'Automatic receipt for order ' . (int) $order_id . ': ' . $error->getMessage(),
                $error->getFile(),
                $error->getLine(),
                pg_error_trace_short($error->getTrace())));
        }

        return null;
    }
}
