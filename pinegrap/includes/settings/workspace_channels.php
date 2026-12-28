<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings - Channels: the channel templates (archive and bring back
 * here, edited on the template screen), the GitHub repositories card (how
 * many are linked; they are linked on GitHub's page of Connections) and the
 * link previews switch and the Calls card (includes/workspace/calls_settings.php).
 * The mailboxes have a category of their own (includes/settings/mailboxes.php);
 * the voice message transcripts are a card of Assistants and agents
 * (includes/settings/workspace_assistants.php).
 *
 * The four parts are folded rows (includes/workspace/channels_fold.php), each
 * holding its card unchanged, printed as one entry of $pg_settings_cards. Which
 * cards belong here is said once, in includes/settings/registry.php; this file
 * holds them, and workspace_channels.save.php writes what they edit.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_SETTINGS_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/github_links.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channels_fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/settings/fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/settings/drawer.php');

$ws_form = !empty($pg_settings_in_dialog) ? 'pg_settings_modal_form' : 'pg_settings_page_form';
$ws_viewer = ws_viewer($user);

// Each part's card and its line of state, by row key; drawn as rows at the
// end in ws_channels_fold_order().
$ws_parts = array();

// ── Channel templates ──
$ws_all = null;
$ws_card = ws_templates_settings_card('', $ws_viewer, $ws_form, $ws_all);

if ($ws_card !== '') {
    // More than five templates: every one in the drawer "Show all N" opens.
    if ($ws_all !== null) {
        $pg_settings_modals[] = pg_settings_drawer('pgset-ws-templates-all', h(lang('Channel templates')), $ws_all, !empty($pg_settings_in_dialog));
    }

    $ws_facts = ws_channels_fold_facts_templates($ws_viewer);
    $ws_parts['ws-templates'] = array('html' => $ws_card) + ws_channels_fold_templates($ws_facts['total'], $ws_facts['archived']);
}

// ── GitHub repositories ──
// No row when the card is not drawn (the links' table is missing or the
// person may not manage them).
$ws_card = ws_github_links_settings_card($ws_viewer);

if ($ws_card !== '') {
    $ws_parts['ws-github'] = array('html' => $ws_card) + ws_channels_fold_github(count(ws_github_links_seen($ws_viewer)));
}

// ── Link previews ──
$ws_card = ws_link_preview_settings_card($ws_viewer);

if ($ws_card !== '') {
    $ws_parts['ws-link-preview'] = array('html' => $ws_card) + ws_channels_fold_link_preview(pg_config_text('ws_link_preview_off') !== '1', pg_demo());
}

// ── Calls ──
$ws_card = ws_calls_settings_card($ws_viewer);

if ($ws_card !== '') {
    $ws_facts = ws_channels_fold_facts_calls();
    $ws_parts['ws-calls'] = array('html' => $ws_card) + ws_channels_fold_calls($ws_facts['on'], $ws_facts['relay'], $ws_facts['lost']);
}

// ── The rows ──
$ws_rows = array();

foreach (ws_channels_fold_order() as $ws_key) {
    if (isset($ws_parts[$ws_key])) {
        $ws_rows[] = array('key' => $ws_key) + ws_channels_fold_face($ws_key) + $ws_parts[$ws_key];
    }
}

$ws_card = pg_settings_fold($ws_rows);

if ($ws_card !== '') {
    $pg_settings_cards[] = $ws_card;
}
