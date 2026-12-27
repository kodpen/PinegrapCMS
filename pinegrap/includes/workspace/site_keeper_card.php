<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - Settings > Assistants and agents, the row "Site keeper": what
 * the keeper does and, where it is not offered, whom to write to for it
 * (site_keeper.php). Drawn for an administrator, once the keeper is open.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper.php');

/**
 * The row's part as the pane takes it, null where no row is drawn.
 *
 * @param array $viewer
 * @return array|null html, line, pill, attention
 */
function ws_site_keeper_part($viewer)
{
    if (!WS_SITE_KEEPER_OPEN || !ws_site_keeper_ready() || !ws_site_keeper_may($viewer)) {
        return null;
    }

    return array('html' => ws_site_keeper_card_html(ws_site_keeper_offered()), 'line' => lang('One assistant for the site\'s daily work'), 'pill' => null, 'attention' => false);
}

/**
 * The card's markup: one sentence, and the contact page where the site
 * cannot have a keeper now. Pure but for lang().
 *
 * @param bool $offered ws_site_keeper_offered()
 * @return string HTML
 */
function ws_site_keeper_card_html($offered)
{
    $said = h(lang('The Site keeper does the daily work you give it by itself and writes to you about what it did.'));

    if (!$offered) {
        $said .= ' ' . lang(array(
            'string' => 'To have it on this site, write to us at {var:1}.',
            'vars'   => '<a href="https://www.kodpen.com/iletisim" target="_blank" rel="noopener">www.kodpen.com/iletisim</a>',
        ));
    }

    return '
    <div id="pgset-ws-keeper" class="pg-set-card">
        <div class="card">
            <div class="card-header bg-reset border-0 pg-title-section">' . h(lang('Site keeper')) . '</div>
            <div class="card-body">
                <p class="pg-field-help m-0">' . $said . '</p>
            </div>
        </div>
    </div>';
}
