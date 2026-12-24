<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Copy into Files" of the products list's view "Picture on another site":
 * puts the outside pictures of the selected products on the waiting list the
 * general job fetches from (includes/fn/product_picture_copy.php).
 *
 * A selection too large for one request goes on in the next: what is left of
 * the press is kept in the session, and the address is opened again.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
$user = validate_user();
validate_ecommerce_access($user);

require_once(PG_FUNCTIONS_DIR . '/includes/fn/bulk_result.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/cron.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_picture_copy.php');

$list_url = PATH . SOFTWARE_DIRECTORY . '/view_products.php';
$liveform = new liveform('view_products');

if ($_POST) {
    validate_token_field();

    $selection = pg_list_table_selection_parse(json_decode((string) ($_POST['selection'] ?? ''), true), time());
    $params = ($selection && ($selection['mode'] === 'condition')) ? $selection['params'] : json_decode((string) ($_POST['list_params'] ?? ''), true);
    $press = $selection ? array(
        'selection' => $selection,
        'params' => is_array($params) ? $params : array(),
        'after' => 0, 'read' => 0, 'asked' => 0, 'waiting' => 0, 'left' => 0) : null;
} else {
    // The press goes on; it was checked when it was made.
    $press = $_SESSION['software']['view_products']['copy_pictures'] ?? null;
}

unset($_SESSION['software']['view_products']['copy_pictures']);

if (!is_array($press)) {
    go($list_url);
}

$refusal = pg_product_pictures_copy_refusal();
$source = pg_product_list_source($user, $press['params']);

if (($refusal !== '') || ($source === null)) {
    $liveform->add_error(h(($refusal !== '') ? $refusal : lang('Access denied')));
    go($list_url);
}

$press = pg_product_pictures_copy_portions($source, $press, (int) $user['id'],
    microtime(true) + pg_cron_tick_budget(15, (float) ($_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true)), (int) ini_get('max_execution_time'), microtime(true)));

if ($press === false) {
    output_error(lang('Query failed.'));
}

if ($press['more']) {
    $_SESSION['software']['view_products']['copy_pictures'] = $press;
    go(PATH . SOFTWARE_DIRECTORY . '/copy_product_pictures.php');
}

// Rows picked that the list no longer holds are counted aloud.
if ($press['selection']['mode'] === 'ids') {
    $gone = pg_bulk_result_gone_sentence(count($press['selection']['ids']) - $press['read']);

    if ($gone !== '') {
        $liveform->add_warning(h($gone));
    }
}

$text = pg_product_pictures_copy_text($press['asked'], $press['waiting'], $press['left']);

if ($press['asked'] > 0) {
    log_activity($text, $_SESSION['sessionusername']);
}

if (($press['asked'] + $press['waiting']) > 0) {
    $liveform->add_notice(h($text));
} else {
    $liveform->add_warning(h($text));
}

go($list_url);
