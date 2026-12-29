<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Agent marks: which picture stands for an assistant, for an agent without a
 * picture of its own and for the model an agent reports. The marks are SVG
 * files of assets/images/agent-marks/, a hexagon each, in two cuts: with a
 * light facet, and plain (-plain) for small sizes. A provider's row names its
 * mark (ws_model_providers()). Not in functions.php: whoever draws a mark
 * loads this file.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/model_agents.php');

/** The largest size, in CSS px, a mark is drawn at without its facet. */
define('PG_AGENT_MARK_PLAIN_MAX', 34);

/**
 * Every mark there is, in the order the Design examples screen draws them,
 * by the name of its file, with the English name of what it stands for. Pure.
 *
 * @return array mark => name
 */
function pg_agent_marks()
{
    return array(
        'claude'   => 'Claude',
        'chatgpt'  => 'ChatGPT',
        'gemini'   => 'Gemini',
        'mistral'  => 'Mistral',
        'llama'    => 'Llama',
        'grok'     => 'Grok',
        'deepseek' => 'DeepSeek',
        'command'  => 'Command',
        'local'    => 'Custom address',
        'agent'    => 'An agent without a picture',
        'other'    => 'Another provider',
    );
}

/**
 * The beginnings of the models' names each mark stands for: the provider
 * rows' own, then those of models no row belongs to. Pure.
 *
 * @return array mark => list of beginnings
 */
function pg_agent_marks_models()
{
    $models = array();

    foreach (ws_model_providers() as $provider) {
        if ($provider['models']) {
            $models[$provider['mark']] = $provider['models'];
        }
    }

    return $models + array(
        'llama'   => array('llama-', 'llama2-', 'llama3-', 'llama4-', 'llama3.', 'codellama-'),
        'command' => array('command-', 'c4ai-command-'),
    );
}

/**
 * The mark of a model by its reported name ("claude-opus-5", "GPT-5.4",
 * "openai/gpt-5.4", "llama3.1:8b"). Pure.
 *
 * @param string $name
 * @return string '' for a name nobody knows
 */
function pg_agent_mark_of_model($name)
{
    // mb_strtolower(): strtolower() follows the locale before PHP 8, and a
    // Turkish one writes another small letter for the I of "GEMINI".
    $name = mb_strtolower(trim((string) $name), 'UTF-8');

    // The maker before the name: "openai/", "models/", "us.anthropic.".
    $slash = strrpos($name, '/');

    if ($slash !== false) {
        $name = substr($name, $slash + 1);
    }

    $name = (string) preg_replace('/^(?:[a-z]+\.)+(?=[a-z])/', '', $name);
    $name = trim((string) preg_replace('/[\s:_-]+/', '-', $name), '-');

    if ($name === '') {
        return '';
    }

    foreach (pg_agent_marks_models() as $mark => $beginnings) {
        foreach ($beginnings as $beginning) {
            // The closing hyphen lets the bare name count ("claude", "o3").
            if (strncmp($name . '-', $beginning, strlen($beginning)) === 0) {
                return $mark;
            }
        }
    }

    return '';
}

/**
 * The file that draws an assistant, an agent or a model, the one place that
 * answers it. Pure.
 *
 * @param string $kind assistant ($name: the provider's id in
 *                     ws_model_providers(), or claude for the site's own
 *                     Claude assistant; one not known gets the dashed
 *                     hexagon), agent (one without a picture of its own,
 *                     whatever its name) or model ($name: the model's name
 *                     as the agent reported it)
 * @param string $name
 * @param int    $size the size it is drawn at, in CSS px
 * @return string the file's path under the software directory; '' for a
 *                model's name nobody knows and for any other kind
 */
function pg_agent_mark_file($kind, $name, $size = 56)
{
    if ($kind === 'assistant') {
        $name = mb_strtolower(trim((string) $name), 'UTF-8');
        $providers = ws_model_providers();
        $mark = ($name === 'claude') ? 'claude' : ($providers[$name]['mark'] ?? 'other');
    } elseif ($kind === 'agent') {
        $mark = 'agent';
    } elseif ($kind === 'model') {
        $mark = pg_agent_mark_of_model($name);
    } else {
        $mark = '';
    }

    return ($mark === '') ? '' : pg_agent_mark_path($mark, $size);
}

/**
 * A mark's file in the cut its size asks for. Pure.
 *
 * @param string $mark a key of pg_agent_marks()
 * @param int    $size in CSS px
 * @return string the path under the software directory
 */
function pg_agent_mark_path($mark, $size)
{
    return 'assets/images/agent-marks/' . $mark . (((int) $size > PG_AGENT_MARK_PLAIN_MAX) ? '' : '-plain') . '.svg';
}
