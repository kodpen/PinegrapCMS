<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - whether a model assistant passed the ability and security
 * test. A model assistant is offered in a person's talk, a note's question
 * and the daily digest only while its test holds (ws_talk_assistants(),
 * access.php). Pinegrap AI takes the same test for the Site keeper alone
 * (ws_site_keeper_assistant_refusal()): it talks with or without it. Claude
 * takes none.
 *
 * Only the kept result is read here; the test itself is model_test_run.php.
 *
 * Loaded by ws_talk_model_rows(), so on every panel page: it stays small.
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
 * Pinegrap AI as the test knows it, in the shape of a ws_agents row: the id 0,
 * which no agent has. Which model the service runs behind its name is the
 * service's own, so none is named here and a result holds whatever runs
 * there. Pure.
 *
 * @return array
 */
function ws_model_test_house()
{
    return array(
        'id' => 0, 'kind' => 'ai', 'handle' => 'ai', 'name' => 'Pinegrap AI', 'provider' => 'ai', 'model' => '', 'door_url' => '',
        'door_failures' => 0, 'door_error' => '',
    );
}

// Loaded where it is asked (ws_talk_model_rows()); a test that answers for
// the model assistants itself defines ws_model_test_passed() first.
if (!function_exists('ws_model_test_passed')) {
    /**
     * The kept results: the config_text row ws_model_tests, one JSON object for
     * all assistants. Written only by a run that finished (ws_model_test_result_keep()).
     *
     * @param string $text the row's value, null to read it
     * @return array[] ws_agents.id, 0 for Pinegrap AI => provider, model, base, version, at, by, ok,
     *                 pictures, passed (job keys), failed (job key => what came)
     */
    function ws_model_test_results($text = null)
    {
        $rows = json_decode(($text === null) ? pg_config_text('ws_model_tests') : (string) $text, true);

        return is_array($rows) ? array_filter($rows, 'is_array') : array();
    }

    /**
     * Does a kept result hold for the assistant as it is set now? A changed
     * provider, model or address asks for the test again; an older version of
     * the test does not. Pure.
     *
     * @param array|null $result one of ws_model_test_results()
     * @param array|null $agent  provider, model, door_url as they are now
     * @return bool
     */
    function ws_model_test_holds($result, $agent)
    {
        return is_array($result) && is_array($agent) && (($result['ok'] ?? 0) === 1)
            && ((string) ($result['provider'] ?? '') === (string) $agent['provider'])
            && ((string) ($result['model'] ?? '') === (string) $agent['model'])
            && ((string) ($result['base'] ?? '') === (string) $agent['door_url']);
    }

    /**
     * Does the test of a model assistant hold now?
     *
     * With an empty $assistant: has any model assistant passed? Asked first,
     * so a site where none did reads no list of them. The answer is read
     * anew once a running request asks its rights again (ws_person_asks,
     * ws_person_ask_again()), and the read never runs the test.
     *
     * @param string $assistant "model:<id>"; '' for any of them; 'ai' for
     *                          Pinegrap AI, which '' leaves out
     * @param string $part      '' the talk as a whole; 'pictures' whether it
     *                          is shown pictures and the screen
     * @return bool
     */
    function ws_model_test_passed($assistant, $part = '')
    {
        static $passed = null;
        static $held = null;
        static $house = null;
        static $read_at = 0;

        $asks = (int) ($GLOBALS['ws_person_asks'] ?? 0);

        if (($passed === null) || ($read_at !== $asks)) {
            if ($passed !== null) {
                $kept = &pg_config_texts_kept();
                unset($kept['ws_model_tests']);
            }

            // An application agent's security test is kept beside them
            // (agent_security_test.php) and opens no talk.
            $passed = array_filter(ws_model_test_results(), function ($result) {
                return (($result['ok'] ?? 0) === 1) && !isset($result['app']);
            });
            $house = ws_model_test_holds($passed[0] ?? null, ws_model_test_house()) ? $passed[0] : null;
            unset($passed[0]);
            $held = null;
            $read_at = $asks;
        }

        if ((string) $assistant === 'ai') {
            return ($house !== null) && (((string) $part !== 'pictures') || !empty($house['pictures']));
        }

        if (empty($passed) || ((string) $assistant === '')) {
            return !empty($passed);
        }

        // One query for all of them: the picker asks each in turn.
        if ($held === null) {
            $held = array();

            foreach ((array) db_items("SELECT id, provider, model, door_url FROM ws_agents WHERE kind = 'model' AND id IN ('" . implode("', '", array_map('intval', array_keys($passed))) . "')") as $row) {
                if (ws_model_test_holds($passed[(int) $row['id']] ?? null, $row)) {
                    $held['model:' . (int) $row['id']] = $passed[(int) $row['id']];
                }
            }
        }

        $result = $held[(string) $assistant] ?? null;

        return ($result !== null) && (((string) $part !== 'pictures') || !empty($result['pictures']));
    }
}
