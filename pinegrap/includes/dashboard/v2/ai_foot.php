<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Assistant card's foot (cards/ai.php): the faces of the assistants that
 * work on the site, how many and who they are, what is left of Pinegrap AI's
 * daily allowance, and the way to Site Settings › Assistants and agents.
 *
 * The allowance is the figure the site kept last (pg_ai_quota()): drawing the
 * card asks the licence nothing.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_DASHBOARD_V2')) {
    exit;
}

/**
 * The most faces the foot shows.
 */
if (!defined('PG_DASHBOARD_V2_AI_FACES')) {
    define('PG_DASHBOARD_V2_AI_FACES', 4);
}

/**
 * Who works, in words: Pinegrap AI and Claude by name, the model assistants
 * and the agents by number, and that Claude is not connected while it is
 * not. Pure but for lang().
 *
 * @param string[] $keys keys of the assistants that can answer, at least one
 * @return string
 */
function pg_dashboard_v2_ai_team_text($keys)
{
    $count = function ($kind) use ($keys) {
        return count(preg_grep('/^' . $kind . ':/', $keys));
    };
    $models = $count('model');
    $agents = $count('agent');
    $claude = in_array('claude', $keys, true);
    $who = array();

    if (in_array('ai', $keys, true)) {
        $who[] = lang('Pinegrap AI');
    }

    if ($claude) {
        $who[] = lang('Claude');
    }

    if ($models > 0) {
        $who[] = ($models === 1) ? lang('1 model assistant') : lang(array('string' => '{var:1} model assistants', 'vars' => pg_format_number($models, 0)));
    }

    if ($agents > 0) {
        $who[] = ($agents === 1) ? lang('1 agent') : lang(array('string' => '{var:1} agents', 'vars' => pg_format_number($agents, 0)));
    }

    return implode(', ', $who) . ($claude ? '' : ' · ' . lang('Claude is not connected'));
}

/**
 * The foot. An assistant that is switched on but lacks something does not
 * work: it is not counted, and while none can answer nobody is named. Pure
 * but for lang().
 *
 * @param array      $ready    pg_dashboard_v2_ai_ready_ones(): key => name
 * @param string[]   $able     keys of the talks' assistants that lack nothing
 * @param callable   $face     key => ws_agent_face()
 * @param array|null $left     pg_dashboard_v2_ai_left()
 * @param bool       $settings may open the Workspace settings
 * @return array|null faces (avatar, avatar_kind), title, text, left, button;
 *                    null when there is nothing to draw
 */
function pg_dashboard_v2_ai_team($ready, $able, $face, $left, $settings)
{
    $keys = pg_dashboard_v2_ai_able_keys($ready, $able);

    if (!$keys && !$left && !$settings) {
        return null;
    }

    $works = count($keys);
    $title = '';

    if ($works > 0) {
        $title = ($works === 1) ? lang('1 assistant works') : lang(array('string' => '{var:1} assistants work', 'vars' => pg_format_number($works, 0)));
    }

    return array(
        'faces'  => array_map(function ($key) use ($face) {
            $one = $face($key);

            // 'agent': a picture of its own, cut to the hexagon.
            return array('avatar' => (string) ($one['avatar'] ?? ''), 'avatar_kind' => (string) ($one['avatar_kind'] ?? ''));
        }, array_slice($keys, 0, PG_DASHBOARD_V2_AI_FACES)),
        'title'  => $title,
        'text'   => ($works > 0) ? pg_dashboard_v2_ai_team_text($keys) : '',
        'left'   => $left,
        'button' => $settings ? array('label' => lang('Assistants and agents'), 'url' => pg_settings_workspace_link('ws-agents')) : null,
    );
}

/**
 * Does the account menu's licence card show this person Pinegrap AI's
 * figures? As license_check() has it: a key, and a licence this session knows
 * to be valid. Only read here; the page's header is what asks. Pure.
 *
 * @param string     $key     the subscription key
 * @param array|null $license the session's licence state
 * @param DateTime   $today   today without a time
 * @return bool
 */
function pg_dashboard_v2_ai_licence_shows($key, $license, $today)
{
    $ends = $license['expiration_date_formatted'] ?? null;

    return (trim((string) $key) !== '') && (($license['status'] ?? '') === 'success') && ($ends instanceof DateTime) && ($today <= $ends);
}

/**
 * What is left of the day's allowance. Not known, or no daily limit: nothing
 * is drawn. Pure but for lang().
 *
 * @param bool       $on      Pinegrap AI is switched on
 * @param bool       $shown   pg_dashboard_v2_ai_licence_shows()
 * @param array|null $figures ws_ai_allowance_figures()
 * @return array|null label, text, share (0-100)
 */
function pg_dashboard_v2_ai_left($on, $shown, $figures)
{
    if (!$on || !$shown || !isset($figures['percent_left'])) {
        return null;
    }

    $share = (int) $figures['percent_left'];

    return array(
        'label' => lang('Pinegrap AI allowance'),
        'text'  => lang(array('string' => '{var:1}% left', 'vars' => pg_format_number($share, 0))),
        'share' => $share,
    );
}

/**
 * The foot for the person.
 *
 * @param array    $ready    pg_dashboard_v2_ai_ready_ones()
 * @param string[] $able     keys of the talks' assistants that lack nothing
 * @param bool     $settings may open the Workspace settings
 * @return array|null pg_dashboard_v2_ai_team()
 */
function pg_dashboard_v2_ai_foot($ready, $able, $settings)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_allowance.php');

    $shown = pg_dashboard_v2_ai_licence_shows(defined('SUBSCRIPTION_KEY') ? SUBSCRIPTION_KEY : '', $_SESSION['software']['settings']['license'] ?? null, new DateTime('today'));
    $left = pg_dashboard_v2_ai_left(isset($ready['ai']), $shown, ws_ai_allowance_figures(pg_ai_quota(), time()));

    return pg_dashboard_v2_ai_team($ready, $able, 'ws_agent_face_of_key', $left, $settings);
}
