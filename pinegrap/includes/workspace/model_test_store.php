<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the two config_text rows of the agents' tests: the run under
 * way (ws_model_test_run_<id>) and the kept results (ws_model_tests). One
 * place for a model assistant's ability test (model_test_run.php) and an
 * application agent's security test (agent_security_test_run.php): both are
 * kept by the agent's id, Pinegrap AI's by 0.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/model_test.php');

/**
 * The config_text row a run stands in.
 *
 * @param int $id ws_agents.id
 * @return string
 */
function ws_model_test_run_name($id)
{
    return 'ws_model_test_run_' . (int) $id;
}

/**
 * The run of an assistant as it is stored now, never the copy kept in this
 * request.
 *
 * @param int $id
 * @return array|null
 */
function ws_model_test_run_read($id)
{
    $kept = &pg_config_texts_kept();
    unset($kept[ws_model_test_run_name($id)]);
    $text = pg_config_text(ws_model_test_run_name($id));
    $run = json_decode($text, true);

    return is_array($run) ? array('text' => $text) + $run : null;
}

/**
 * Writes the run, only over the one this request read or wrote last: one
 * stopped or replaced meanwhile is not brought back.
 *
 * @param int   $id
 * @param array $run by reference: text, the row as it now stands
 * @return bool
 */
function ws_model_test_run_write($id, &$run)
{
    $run['seen'] = time();
    $run['n'] = (int) ($run['n'] ?? 0) + 1;
    $before = (string) ($run['text'] ?? '');
    $text = (string) json_encode(array_diff_key($run, array('text' => 1)), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);

    if (!pg_config_text_claim(ws_model_test_run_name($id), $before, $text)) {
        return false;
    }

    $run['text'] = $text;

    return true;
}

/**
 * Keeps a result among all agents', dropping those of agents that are gone.
 * Another agent's result written meanwhile is kept.
 *
 * @param int   $id     ws_agents.id, 0 for Pinegrap AI
 * @param array $result ws_model_test_results()'s entry
 * @return bool
 */
function ws_model_test_result_keep($id, $result)
{
    $there = array_map('intval', (array) db_values("SELECT id FROM ws_agents WHERE kind IN ('model', 'app')"));

    for ($try = 0; $try < 5; $try++) {
        $kept = &pg_config_texts_kept();
        unset($kept['ws_model_tests']);
        $before = pg_config_text('ws_model_tests');

        $all = array_intersect_key(ws_model_test_results($before), array_flip(array_merge(array(0), $there)));
        $all[(int) $id] = $result;

        $text = (string) json_encode((object) $all, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if (pg_config_text_claim('ws_model_tests', $before, $text)) {
            $kept['ws_model_tests'] = $text;

            return true;
        }
    }

    return false;
}
