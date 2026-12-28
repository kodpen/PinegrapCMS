<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the folded rows of Site Settings > Channels
 * (includes/settings/fold.php): the rows' order, names and icons, and each
 * part's one line of state with its pill. The ws_channels_fold_<part>()
 * lines are pure but for lang(); the facts they take are read by
 * ws_channels_fold_facts_<part>().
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
 * The rows' keys in reading order: Channel templates, GitHub repositories,
 * Link previews, Calls. A key is its card's id without pgset-.
 *
 * @return string[]
 */
function ws_channels_fold_order()
{
    return array('ws-templates', 'ws-github', 'ws-link-preview', 'ws-calls');
}

/**
 * A row's name, icon and tone.
 *
 * @param string $key one of ws_channels_fold_order()
 * @return array name, icon, tone
 */
function ws_channels_fold_face($key)
{
    switch ($key) {
        case 'ws-templates':
            return array('name' => lang('Channel templates'), 'icon' => 'bi-layout-text-window', 'tone' => 'pg-tone-violet');
        case 'ws-github':
            return array('name' => lang('GitHub repositories'), 'icon' => 'bi-github', 'tone' => '');
        case 'ws-link-preview':
            return array('name' => lang('Link previews'), 'icon' => 'bi-link-45deg', 'tone' => 'pg-tone-blue');
        default:
            return array('name' => lang('Calls'), 'icon' => 'bi-telephone', 'tone' => 'pg-tone-teal');
    }
}

/**
 * The pill of a part switched on or off by one switch.
 *
 * @param bool $on
 * @return array words, tone
 */
function ws_channels_fold_switch_pill($on)
{
    return $on ? array(lang('On'), 'pg-tone-teal') : array(lang('Off'), 'pg-tone-gray');
}

/**
 * The channel templates' line: how many the card lists, and how many of
 * them are in the archive.
 *
 * @param int $total    every template the card lists, built-in and archived ones too
 * @param int $archived
 * @return array line, pill, attention
 */
function ws_channels_fold_templates($total, $archived)
{
    $total = max(0, (int) $total);
    $archived = max(0, (int) $archived);

    if ($total === 0) {
        $line = lang('No template yet');
    } elseif ($total === 1) {
        $line = lang('1 template');
    } else {
        $line = lang(array('string' => '{var:1} templates', 'vars' => $total));
    }

    if ($archived > 0) {
        $line .= ' · ' . lang(array('string' => '{var:1} in the archive', 'vars' => $archived));
    }

    return array('line' => $line, 'pill' => null, 'attention' => false);
}

/**
 * The GitHub repositories' line: how many are linked. They are linked on
 * GitHub's page of Connections, never here.
 *
 * @param int $count
 * @return array line, pill, attention
 */
function ws_channels_fold_github($count)
{
    $count = max(0, (int) $count);

    if ($count === 0) {
        $line = lang('No repository is linked yet');
    } elseif ($count === 1) {
        $line = lang('1 repository linked');
    } else {
        $line = lang(array('string' => '{var:1} repositories linked', 'vars' => $count));
    }

    return array('line' => $line, 'pill' => null, 'attention' => false);
}

/**
 * The link previews' line: what the switch does, or on a demonstration
 * site that no address is read; the pill as the card's own.
 *
 * @param bool $on   the switch
 * @param bool $demo a demonstration site
 * @return array line, pill, attention
 */
function ws_channels_fold_link_preview($on, $demo)
{
    if ($demo) {
        return array('line' => lang('A demonstration site reads no web addresses.'), 'pill' => ws_channels_fold_switch_pill(false), 'attention' => false);
    }

    return array('line' => lang('A card under a message\'s first web address'), 'pill' => ws_channels_fold_switch_pill((bool) $on), 'attention' => false);
}

/**
 * The calls' line: voice and video calls, and whether the site has a relay
 * (TURN) of its own.
 *
 * @param bool $on    the calls switch
 * @param bool $relay at least one relay address is set
 * @param bool $lost  the relay's stored secret does not open: calls go
 *                    without the relay
 * @return array line, pill, attention
 */
function ws_channels_fold_calls($on, $relay, $lost = false)
{
    $lost = $on && $relay && $lost;

    return array(
        'line'      => lang('Voice and video calls') . ' · ' . ($lost ? lang('the relay\'s secret cannot be read: enter it again') : ($relay ? lang('your own relay server') : lang('no relay of your own'))),
        'pill'      => ws_channels_fold_switch_pill((bool) $on),
        'attention' => $lost,
    );
}

/* ---------------------------------------------------------------------------
   The facts, read where the cards read them
   --------------------------------------------------------------------------- */

/**
 * @param array $viewer ws_viewer()
 * @return array total, archived
 */
function ws_channels_fold_facts_templates($viewer)
{
    $total = 0;
    $archived = 0;

    foreach (ws_templates_list($viewer, true) as $template) {
        $total++;

        if (!empty($template['archived'])) {
            $archived++;
        }
    }

    return array('total' => $total, 'archived' => $archived);
}

/**
 * @return array on, relay, lost
 */
function ws_channels_fold_facts_calls()
{
    $settings = ws_calls_settings();

    return array('on' => !empty($settings['on']), 'relay' => !empty($settings['turn_url']), 'lost' => ws_calls_turn_secret_lost($settings));
}
