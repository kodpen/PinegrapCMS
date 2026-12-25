<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * ERP - what a step of the order's documents card answered, shown on the
 * card itself.
 *
 * erp_order_flow.php runs the step and returns to the card's place on the
 * order screen. The page's own messages are drawn at its top, far above the
 * card, so a refusal there was not seen by the person who pressed the button.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

/**
 * Keeps a step's answer for the card's next drawing.
 *
 * @param int   $order_id
 * @param bool  $success
 * @param array $texts  plain sentences
 * @return void
 */
function erp_order_flow_answer_keep($order_id, $success, array $texts)
{
    $texts = array_values(array_filter(array_map('strval', $texts), 'strlen'));

    if ($texts) {
        $_SESSION['software']['erp_order_flow_answer'][(int) $order_id] = array('success' => (bool) $success, 'texts' => $texts);
    }
}

/**
 * The kept answer of an order's step, drawn once.
 *
 * @param int $order_id
 * @return string  HTML, '' when there is none
 */
function erp_order_flow_answer_take($order_id)
{
    $answer = $_SESSION['software']['erp_order_flow_answer'][(int) $order_id] ?? null;
    unset($_SESSION['software']['erp_order_flow_answer'][(int) $order_id]);

    if (!is_array($answer)) {
        return '';
    }

    return '
    <div class="px-5 pb-5">
        <div class="alert theme-' . ($answer['success'] ? 'success' : 'danger') . ' d-flex align-items-start gap-3 mb-0" role="' . ($answer['success'] ? 'status' : 'alert') . '">
            <i class="bi ' . ($answer['success'] ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill') . '" aria-hidden="true"></i>
            <div class="flex-grow-1 min-w-0">' . implode('<br />', array_map('h', $answer['texts'])) . '</div>
        </div>
    </div>';
}
