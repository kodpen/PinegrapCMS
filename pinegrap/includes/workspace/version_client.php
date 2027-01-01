<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the application connected by sign-in (OAuth, MCP) a version of
 * a canvas or a live page was written through. The version's document names
 * it in its "by", beside the kind "person": the connection's number and its
 * name at that moment. It is no agent and no right comes from it; it is only
 * shown. Loaded by whoever meets such a version.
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
 * The "by" of a version a person's connection writes. The name is the
 * application's own words: control characters go and it is cut to what
 * oauth_clients keeps, so the short tail the cards read of a canvas's
 * document holds it whole. Pure.
 *
 * @param int    $client oauth_clients id
 * @param string $name   the application's name now
 * @return array id, kind, handle, client, name
 */
function ws_version_client_by($client, $name)
{
    $name = preg_replace('/[\p{C}\p{Zl}\p{Zp}]+/u', ' ', (string) $name);

    return array('id' => 0, 'kind' => 'person', 'handle' => '', 'client' => (int) $client, 'name' => mb_substr(trim((string) $name), 0, 100));
}

/**
 * The connection a version's "by" names, or null: an agent's version, a
 * person's own, or one kept before the application was written. Pure.
 *
 * @param mixed $by decoded as arrays
 * @return array|null id, name
 */
function ws_version_client($by)
{
    if (!is_array($by) || (($by['kind'] ?? '') !== 'person') || !is_numeric($by['client'] ?? null) || ((int) $by['client'] <= 0)) {
        return null;
    }

    return array('id' => (int) $by['client'], 'name' => is_string($by['name'] ?? null) ? $by['name'] : '');
}

/**
 * The name the application of a version is shown under: its present one
 * while it is connected to the site, else the one written then.
 *
 * @param mixed $by decoded as arrays
 * @return string '' when the version names no connection
 */
function ws_version_client_name($by)
{
    $client = ws_version_client($by);

    if (!$client) {
        return '';
    }

    $names = ws_message_via_names(array(array('via_client_id' => $client['id'])));
    $name = (string) ($names[$client['id']] ?? '');

    return ($name !== '') ? $name : (($client['name'] !== '') ? $client['name'] : lang('Unnamed application'));
}
