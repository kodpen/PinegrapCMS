<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings › E-mail's two tabs (includes/settings/email.php): each
 * tab's state pill, and the tab control and panels the category's cards are
 * drawn in. Pure but for lang().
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
 * The E-mail sending tab's pill: Sign-in needed while a connected account
 * system e-mail or campaigns leave through must be connected again (as How
 * e-mail leaves says: pg_mail_settings_ready() counts such an account, yet
 * nothing leaves through it), Not set up while the site has no way to send
 * (pg_mail_settings_ready()), Check the domain while SPF, DKIM or DMARC is
 * wrong or missing, else Ready. A lookup that could not run says nothing
 * against the domain.
 *
 * A server stored without its password says so (Password missing) instead.
 *
 * @param bool   $ready   pg_mail_settings_ready()
 * @param array  $health  pg_mail_domain_health(): spf, dkim, dmarc, each
 *                        with its state (ok, warning, error, unknown)
 * @param string $missing pg_mail_settings_missing()
 * @param bool   $sign_in the 'ask' of pg_mail_way_read() of system e-mail
 *                        or of campaigns
 * @return array words, tone (a pg-tone- class)
 */
function pg_email_tab_sending_state($ready, $health, $missing = '', $sign_in = false)
{
    if ($sign_in) {
        return array('words' => lang('Sign-in needed'), 'tone' => 'pg-tone-amber');
    }

    if (!$ready) {
        return ($missing === 'password')
            ? array('words' => lang('Password missing'), 'tone' => 'pg-tone-amber')
            : array('words' => lang('Not set up'), 'tone' => 'pg-tone-gray');
    }

    foreach (array('spf', 'dkim', 'dmarc') as $record) {

        $state = (string) ($health[$record]['state'] ?? 'unknown');

        if (in_array($state, array('warning', 'error'), true)) {
            return array('words' => lang('Check the domain'), 'tone' => 'pg-tone-amber');
        }
    }

    // Another domain the site sends from (pg_mail_sender_domains_health()).
    foreach ((array) ($health['others'] ?? array()) as $other) {
        if (in_array($other['state'], array('warning', 'error'), true)) {
            return array('words' => lang('Check the domain'), 'tone' => 'pg-tone-amber');
        }
    }

    return array('words' => lang('Ready'), 'tone' => 'pg-tone-teal');
}

/**
 * The Mailboxes tab's pill from its boxes' states (ws_mail_box_state()
 * keys): No box, Error, Sign-in needed, then how many are read, Off when
 * every box is off, else none: a box on without a server (none) is not
 * read, but it is not off either, as the Mailboxes row says
 * (ws_mail_settings_boxes_face()).
 *
 * @param string[] $keys off | sign_in | error | reading | none, one a box
 * @return array|null words, tone (a pg-tone- class); null for no pill
 */
function pg_email_tab_mailboxes_state($keys)
{
    $keys = array_values((array) $keys);

    if ($keys === array()) {
        return array('words' => lang('No box'), 'tone' => 'pg-tone-gray');
    }

    if (in_array('error', $keys, true)) {
        return array('words' => lang('Error'), 'tone' => 'pg-tone-rose');
    }

    if (in_array('sign_in', $keys, true)) {
        return array('words' => lang('Sign-in needed'), 'tone' => 'pg-tone-amber');
    }

    $reading = count(array_keys($keys, 'reading', true));

    if ($reading > 0) {
        return array('words' => lang(array('string' => '{var:1} reading', 'vars' => $reading)), 'tone' => 'pg-tone-teal');
    }

    return (array_unique($keys) === array('off')) ? array('words' => lang('Off'), 'tone' => 'pg-tone-gray') : null;
}

/**
 * A category's tab control, the Design examples' tabs with a state: the
 * taller segmented control as a tablist, each tab its label and its state
 * pill (the word in the pill's title too, for the phone, where the pill is
 * its dot). Nothing is drawn for a single tab: a reader with one tab's
 * right sees its panel alone.
 *
 * @param string $key    the category's key
 * @param array  $tabs   tab key => array(label)
 * @param string $first  the tab shown first
 * @param array  $states tab key => array(words, tone), as the pills say
 * @return string HTML
 */
function pg_email_tabs_html($key, $tabs, $first, $states)
{
    if (count($tabs) < 2) {
        return '';
    }

    $html = '<div class="pg-seg pg-seg-tall" role="tablist" aria-label="' . h(lang('E-mail')) . '" data-pg-set-pane="' . h($key) . '">';

    foreach ($tabs as $tab_key => $tab) {
        $panel = pg_settings_tab_section($key, $tab_key);
        $on = ($tab_key === $first);
        $state = $states[$tab_key] ?? null;

        $html .= '<button type="button" class="pg-seg-item" role="tab" id="' . h($panel) . '-tab" aria-selected="' . ($on ? 'true' : 'false') . '" aria-controls="' . h($panel) . '"'
            . ($on ? '' : ' tabindex="-1"') . ' data-pg-set-tab>' . h($tab['label'])
            . ($state ? ' <span class="pg-pill ' . h($state['tone']) . '" title="' . h($state['words']) . '"><span>' . h($state['words']) . '</span></span>' : '')
            . '</button>';
    }

    return '<div>' . $html . '</div></div>';
}

/**
 * A tab's panel around its cards. With more than one tab it is a tabpanel,
 * hidden unless it is the first shown; a hidden field says the tab's cards
 * were posted, so a save writes only the tabs whose fields it carries
 * (includes/settings/email.save.php).
 *
 * @param string $key    the category's key
 * @param string $tab    the tab's key
 * @param string $cards  the tab's cards, HTML
 * @param bool   $tabbed more than one tab is drawn
 * @param bool   $shown  the panel is the one shown first
 * @return string HTML
 */
function pg_email_tab_panel_html($key, $tab, $cards, $tabbed, $shown)
{
    $panel = pg_settings_tab_section($key, $tab);

    return '<div class="pg-settings-body" id="' . h($panel) . '" data-pg-set-tabpanel'
        . ($tabbed ? ' role="tabpanel" aria-labelledby="' . h($panel) . '-tab"' . ($shown ? '' : ' hidden') : '') . '>'
        . '<input type="hidden" name="' . h($key . '_' . $tab . '_tab') . '" value="1">'
        . $cards . '</div>';
}

/**
 * The Mailboxes tab's own buttons, by their posted name: Finish of Add a
 * mailbox and a box drawer's save, Test connection (the sheet's and a
 * box's), Turn off or on, Remove, Bring in an .eml file, Allow again, and
 * the incoming mail rules' Add rule and Delete, and Discard of a box Add a
 * mailbox left before Finish. Pure.
 *
 * @return string[]
 */
function pg_email_mailbox_actions()
{
    return array('ws_mail_box_save', 'ws_mail_add_test', 'ws_mail_test', 'ws_mail_switch', 'ws_mail_remove',
        'ws_mail_eml', 'ws_mail_allow', 'ws_mail_rule_add', 'ws_mail_rule_delete', 'ws_mail_add_discard');
}

/**
 * Which tab's save a post of Site Settings › E-mail runs (email.save.php).
 * Both tabs are one form, so a post carries the fields of both: a post that
 * names a mailbox action runs the Mailboxes save alone, never E-mail
 * sending's (which writes every field of its cards, from whatever the page
 * held); any other post runs E-mail sending's when its cards were posted,
 * and no mailbox action. A tab the reader may not open never runs. Pure.
 *
 * @param array $tabs the reader's open tabs (pg_settings_tabs_open())
 * @param array $post $_POST
 * @return string[] sending and/or mailboxes, in that order
 */
function pg_email_save_parts($tabs, $post)
{
    foreach (pg_email_mailbox_actions() as $action) {
        if (array_key_exists($action, $post)) {
            return isset($tabs['mailboxes']) ? array('mailboxes') : array();
        }
    }

    return (isset($tabs['sending']) && array_key_exists('email_sending_tab', $post)) ? array('sending') : array();
}
