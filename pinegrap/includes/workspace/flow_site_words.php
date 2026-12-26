<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the language of what a ready-made flow writes. What a ready
 * setup or a gallery template sends to somebody outside the shop is written
 * in the site's own language, as the e-mails of an order are; what it writes
 * for the shop's own people (a task, a notice, the flow's name) stays in the
 * panel language of the person who presses it.
 *
 * The list is built twice, once as the request speaks and once in the site's
 * language, and the texts of the boxes that write outside are taken from the
 * second. Whoever writes a setup or a template marks nothing.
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
 * The texts a box sends to somebody outside the shop: an e-mail, an SMS or
 * a WhatsApp message to the person of the run's record, an e-mail to a
 * contact group. One to a typed address or number is the shop's own. A new
 * box that writes to a customer gets its line here. Pure.
 *
 * @param string $kind
 * @param array  $config the box's settings
 * @return string[] the settings' keys, none for a box of the shop's own
 */
function ws_flow_outside_keys($kind, $config)
{
    if (!in_array((string) ($config['recipient'] ?? ''), array('record_person', 'group'), true)) {
        return array();
    }

    switch ((string) $kind) {
        case 'email':
            return array('subject', 'body');

        case 'sms':
            return array('text');

        case 'whatsapp':
            return array_merge(ws_step_whatsapp_var_keys(), array('fallback_subject', 'fallback_body'));
    }

    return array();
}

/**
 * What $build gives, with the texts its boxes send outside the shop in the
 * site's own language. $build is run as the request speaks first, so what
 * it leaves behind for the rest of the request is in the panel's language.
 *
 * @param callable $build    gives an array holding boxes (kind, config) at
 *                           any depth, the same boxes in every language
 * @param string   $language the site's language, '' for pg_tr_source_language()
 * @return array
 */
function ws_flow_site_worded(callable $build, $language = '')
{
    $language = ((string) $language !== '') ? (string) $language : pg_tr_source_language();
    $panel = $build();

    if (lang(array('info' => true)) === $language) {
        return $panel;
    }

    return ws_flow_site_words_put($panel, pg_tr_hold_language($language, $build));
}

/**
 * $panel with the texts its boxes send outside the shop taken from $site,
 * the same list in the site's language. Pure.
 *
 * @param array $panel
 * @param array $site
 * @return array
 */
function ws_flow_site_words_put($panel, $site)
{
    foreach ($panel as $key => $value) {
        if (is_array($value) && is_array($site[$key] ?? null)) {
            $panel[$key] = ws_flow_site_words_put($value, $site[$key]);
        }
    }

    if (is_string($panel['kind'] ?? null) && is_array($panel['config'] ?? null)) {
        foreach (ws_flow_outside_keys($panel['kind'], $panel['config']) as $key) {
            if (isset($panel['config'][$key], $site['config'][$key])) {
                $panel['config'][$key] = $site['config'][$key];
            }
        }
    }

    return $panel;
}
