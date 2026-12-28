<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - whether a form sent to a flow's web address carries the
 * flow's own key. The firewall asks it before its signature scan
 * (waf_signed_form_scripts()) and loads this file for flow_start.php alone:
 * a form service posts what its customer wrote, and a refusal counted
 * against the service's own address.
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
 * Whether this request is a form for a flow that takes calls now, with that
 * flow's key. A form over WS_FLOW_WEB_BODY_MAX, one without a length and one
 * with a field that is a list are not looked at: they are scanned as any
 * form. ws_flow_web_receive() checks the key again and counts a wrong one.
 *
 * @return bool
 */
function ws_flow_web_form_keyed()
{
    $length = isset($_SERVER['CONTENT_LENGTH']) ? (string) $_SERVER['CONTENT_LENGTH'] : '';
    $flow_id = (isset($_GET['flow']) && is_string($_GET['flow']) && ctype_digit($_GET['flow'])) ? (int) $_GET['flow'] : 0;

    if (($flow_id <= 0) || !ctype_digit($length) || (array_filter($_POST, 'is_array') !== array())) {
        return false;
    }

    if (!function_exists('ws_flow_web_receive')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    }

    $given = ws_flow_web_given_key($_GET, $_SERVER);

    if (((int) $length > WS_FLOW_WEB_BODY_MAX) || !ws_flow_web_secret_shape($given)
        || !pg_flows_enabled() || !ws_flows_ready() || !pg_schema_has('config_text')) {
        return false;
    }

    $flow = ws_flow($flow_id);

    if (!is_array($flow) || !ws_flow_web_secret_matches(ws_flow_web_secret($flow_id), $given)) {
        return false;
    }

    $version = ((int) $flow['version_id'] > 0) ? ws_flow_version($flow['version_id']) : null;

    return is_array($version) && ws_flow_web_starts_runs($flow['status'], ws_flow_graph_of($version));
}
