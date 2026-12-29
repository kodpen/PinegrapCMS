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
 * What the keeper does and, where the site cannot have one now, the contact
 * page. Pure but for lang().
 *
 * @param bool $offered ws_site_keeper_offered()
 * @return string HTML
 */
function ws_site_keeper_sentence_html($offered)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');
    $said = h(WS_SITE_KEEPER_ALONE ? lang('The Site keeper does the daily work you give it by itself and writes to you about what it did.')
        : lang('The Site keeper does the daily work you give it, asks you on a card before each change and writes to you about what it did.'));

    if (!$offered) {
        $said .= ' ' . lang(array(
            'string' => 'To have it on this site, write to us at {var:1}.',
            'vars'   => '<a href="https://www.kodpen.com/iletisim" target="_blank" rel="noopener">www.kodpen.com/iletisim</a>',
        ));
    }

    return $said;
}

/**
 * The card's markup: the sentence and, where the site can have a keeper,
 * the way to its screen. Pure but for lang().
 *
 * @param bool $offered ws_site_keeper_offered()
 * @return string HTML
 */
function ws_site_keeper_card_html($offered)
{
    return '
    <div id="pgset-ws-keeper" class="pg-set-card">
        <div class="card">
            <div class="card-header bg-reset border-0 pg-title-section">' . h(lang('Site keeper')) . '</div>
            <div class="card-body">
                <p class="pg-field-help m-0">' . ws_site_keeper_sentence_html($offered) . '</p>'
                . ($offered ? '
                <a class="pg-button pg-button-quiet pg-button-sm mt-3" href="site_keeper.php"><i class="bi bi-house-check" aria-hidden="true"></i>' . h(lang('Open the Site keeper')) . '</a>' : '') . '
            </div>
        </div>
    </div>';
}
