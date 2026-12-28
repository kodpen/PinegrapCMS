<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: what goes with every step of a talk beside its conversation,
 * for the Context figure (ws_talk_context(), assistant_talk_told.php): the
 * definitions of the tools a step is sent and the standing instructions.
 * An estimate, four characters a token: ws_ai_requests.tokens_in is the sum
 * of all the calls of a request, so no count of one step is kept.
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
 * The tokens of the tools and of the standing instructions the last step of
 * the conversation was sent, which the next one is sent again: the tools the
 * newest question's words called for (ws_ai_tools_offered()), never every
 * tool the site could offer. Those given only to ask for a permission the
 * application lacks are left out: they weigh some 30 tokens, and finding
 * them loads the whole API into a panel request. None before the first
 * turn, and for Claude, whose tools and instructions are its own.
 *
 * @param array   $talk
 * @param array   $viewer its person
 * @param array[] $turns  ws_talk_told_turns()
 * @return array tools, rules: tokens
 */
function ws_talk_context_sent($talk, $viewer, $turns)
{
    $none = array('tools' => 0, 'rules' => 0);
    $assistant = (string) ($talk['assistant'] ?? '');
    $newest = end($turns);

    if (!$newest || ($assistant === 'claude')) {
        return $none;
    }

    $row = db_item("SELECT * FROM ws_ai_requests
        WHERE channel_id = '" . (int) $talk['id'] . "' AND message_id = '" . (int) $newest['id'] . "' ORDER BY id DESC LIMIT 1");
    // A line asked in the Studio had its page's tools; the talk has its own.
    $row = array('page_id' => 0, 'channel_id' => (int) $talk['id'], 'requested_by' => (int) $viewer['id'], 'agent' => $assistant)
        + (is_array($row) ? $row : array('id' => 0, 'message_id' => (int) $newest['id']));
    // While the request runs its state names the groups load_tools brought.
    $state = json_decode((string) ($row['ai_state'] ?? ''), true);
    $state = array('request' => ws_talk_person_words($newest['words'], $newest['asked_on'] ?? ''), 'tools_loaded' => (array) ($state['tools_loaded'] ?? array()));
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_request_asks.php');
    $earlier = array_reverse(ws_talk_rows_words(array_slice($turns, 0, -1), 'words'));
    $state['groups_kept'] = ws_ai_groups_kept($state['request'], $earlier);
    $state['groups_kept'] = array_merge($state['groups_kept'], ws_talk_screen_groups((string) ($newest['asked_on'] ?? '')));

    $count = function () use ($row, $state, $earlier) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_tool_files.php');
        $asker = ws_ai_viewer((int) $row['requested_by']);
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_change_kinds.php');
        $row['change_kinds'] = $asker ? ws_ai_change_kinds_start($row, $asker, $state['request'], '', '', $earlier) : array();
        $tools = ws_assistant_window_tools(ws_ai_tools($row), ws_assistant_window_of($row));

        return array(
            'tools' => ws_talk_tokens((string) json_encode(ws_ai_tools_offered($row, $state, $tools), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)),
            'rules' => $asker ? ws_talk_tokens(ws_ai_system_prompt($row, $asker, ws_ai_readable_types($asker) + ws_record_ai_kinds($row, $asker))) : 0,
        );
    };

    $model = ws_talk_model_id($assistant);

    if ($model === 0) {
        return $count();
    }

    $agent = ws_model_agent_row($model);

    return $agent ? ws_model_run_as($agent, $count) : $none;
}

/**
 * Today and This month of the licence, with Pinegrap AI; null with another
 * assistant and where the Studio's files are not installed.
 *
 * @param string $assistant
 * @return array|null pg_design_ai_usage()
 */
function ws_talk_context_usage($assistant)
{
    if (((string) $assistant !== 'ai') || !is_file(PG_FUNCTIONS_DIR . '/includes/designer_ai_context.php')) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/ai_quota.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai_context.php');

    return pg_design_ai_usage();
}
