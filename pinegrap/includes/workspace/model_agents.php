<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - model assistants: agents of kind 'model' in the registry
 * (ws_agents), each the chat API of a provider (a row of
 * ws_model_providers(), or a custom address such as Ollama) with its own
 * handle, sealed key and model. The site answers their
 * requests (ws_ai_requests.agent = 'model:<id>') with Pinegrap AI's loop,
 * ws_ai_step(): the same briefing, tools, proposals and approvals, only the
 * address, the key, the model and the application it writes through are the
 * assistant's. The agent card (agents_settings.php) keeps its row. While one runs, ws_model_running() holds it and the few
 * places of ai.php that reach the gateway or its config read it from there;
 * the loop's failure sentences name it (ws_model_loop_sentence()), its own
 * row in a channel says whether it is asked there
 * (ws_model_channel_allowed()) and the activity log's line of its answer
 * names it (ws_model_log_answered()).
 *
 * For a model agent the door is the site itself, so no knock goes out;
 * door_url holds the chat API's base address where the provider has no
 * fixed one (Azure OpenAI, a custom server).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agents.php');

/** The longest a model agent's requests wait after a failed call, in seconds. */
define('WS_MODEL_HOLD_MAX', 3600);

/** The version of Anthropic's API the Messages calls are written for. */
define('WS_MODEL_ANTHROPIC_VERSION', '2026-10-21');

/** The answer's length limit of an Anthropic call that names none (the API requires one). */
define('WS_MODEL_ANTHROPIC_MAX_TOKENS', 4096);

/**
 * The fewest tokens Anthropic caches, the least any of its models takes
 * (models before the newest want 1,024 to 4,096): a cache mark ends a start
 * at least this long. A start too short for its model is answered uncached,
 * with no error and no charge for writing.
 */
define('WS_MODEL_ANTHROPIC_CACHE_MIN', 512);

/** The tokens a call that thinks deeply gets beside its answer's: thinking counts toward the limit. */
define('WS_MODEL_THINK_ROOM', 8000);

/** Characters counted as one token when a start's length is guessed. */
define('WS_MODEL_ANTHROPIC_CACHE_CHARS', 4);

/**
 * The chat APIs a model assistant can use, in the order they are listed: by
 * name, letters compared without case, "Custom address" last. A provider is
 * a row; whatever differs between two of them is a field of the row, read by
 * ws_model_marks() and the functions below, never a brand asked for in code.
 *
 * The call: name, base (the address before /chat/completions; '' when the
 * person gives it, then base_example shows one), api (absent for an
 * OpenAI-shaped chat API; anthropic for Anthropic's Messages API, whose
 * request and answer ws_model_payload() and ws_model_http() translate),
 * key (required), header (bearer; api-key for Azure, which also takes the
 * bearer; x-api-key for Anthropic, which takes no bearer), http
 * (a plain http address allowed: only a custom server on the local network),
 * tokens (max_completion_tokens where the API wants it instead of
 * max_tokens), model_hint (hint_lang when it is a sentence to translate,
 * not a model name).
 *
 * The marks: tools (its models call tools), pictures (url: by an address,
 * data: the picture itself as a data URL), files (the part it takes a PDF
 * in: file, as chat completions and the Responses API do; document,
 * Anthropic's block; document_url, Mistral's; '' where its pages name none
 * for the PDF itself: the model is told it could not be shown), tools_api
 * (responses where the provider's newest models call tools only through its
 * Responses API: the row is then called there, whatever its model; absent:
 * the API of the call), forced (false where tool_choice "required" is
 * refused), parallel (it takes parallel_tool_calls; false also where its
 * pages do not name it), list (the path of its model list where it is not
 * /models, '' where the names are the customer's own), think
 * (the body's fields that ask for deep thought, as the provider's page names
 * them for a call with tools through the API used here; absent where it
 * names none, and never guessed from a model's name), echo (what a thinking
 * model's answer carries and wants back with its tool calls: a field of the
 * message, or of each call).
 *
 * The names people type for it (names), a sentence for a name that is no
 * provider of its own (name_notes), the name of its assistant where people
 * know that one better (known), and terms (what the provider does with
 * what is sent) with terms_url.
 *
 * Its picture, read by pg_agent_mark_file() (agent_marks.php): mark (the file
 * of its drawn mark; other, the dashed hexagon, where no shape is drawn for
 * it) and models (the beginnings of its models' names, in small letters and
 * up to a hyphen; none where the models are other makers' or have no mark).
 * Pure.
 *
 * @return array[] by provider id
 */
function ws_model_providers()
{
    return array(
        'alibaba' => array(
            // The address holds the customer's workspace and region, and the
            // key belongs to that region.
            'name' => 'Alibaba Cloud (Qwen)', 'base' => '', 'base_example' => 'https://your-workspace.ap-southeast-1.maas.aliyuncs.com/compatible-mode/v1', 'key' => true, 'header' => 'bearer', 'http' => false,
            'tokens' => 'max_tokens', 'model_hint' => 'qwen4-max',
            'tools' => true, 'pictures' => array('url', 'data'), 'files' => '', 'forced' => false, 'parallel' => true,
            'think' => array('enable_thinking' => true),
            'names' => array('Qwen', 'Alibaba', 'Alibaba Cloud', 'Model Studio'),
            'mark' => 'other', 'models' => array(),
            'terms' => 'Alibaba Cloud does not train on what is sent, and stores what the model calls produce; it is processed in the region of the address you give.',
            'terms_url' => 'https://www.alibabacloud.com/help/en/model-studio/privacy-notice',
        ),
        'anthropic' => array(
            'name' => 'Anthropic', 'base' => 'https://api.anthropic.com/v1', 'api' => 'anthropic', 'key' => true, 'header' => 'x-api-key', 'http' => false,
            // Its list comes twenty at a time unless more are asked for.
            'list' => '/models?limit=1000',
            'tokens' => 'max_tokens', 'model_hint' => 'a model name from Anthropic\'s model list', 'hint_lang' => true,
            // The newest models refuse a forced choice.
            'tools' => true, 'pictures' => array('url', 'data'), 'files' => 'document', 'forced' => false, 'parallel' => true,
            'think' => array('output_config' => array('effort' => 'high')),
            'names' => array('Anthropic'),
            'mark' => 'claude', 'models' => array('claude-'),
            'terms' => 'Anthropic does not train on what is sent through its API unless you allow it, and deletes it within 30 days, keeping it longer only to enforce its usage policy or where the law requires it.',
            'terms_url' => 'https://privacy.claude.com/en/articles/7996866-how-long-do-you-store-my-organization-s-data',
        ),
        'azure' => array(
            'name' => 'Azure OpenAI', 'base' => '', 'base_example' => 'https://your-resource.openai.azure.com/openai/v1', 'key' => true, 'header' => 'api-key', 'http' => false, 'list' => '',
            'tokens' => 'max_completion_tokens', 'model_hint' => 'your deployment name', 'hint_lang' => true,
            'tools' => true, 'pictures' => array('url', 'data'), 'files' => 'file', 'forced' => true, 'parallel' => true,
            'names' => array('Azure', 'Azure OpenAI', 'Copilot', 'Microsoft Copilot', 'Microsoft 365 Copilot'),
            'name_notes' => array('copilot' => 'Microsoft Copilot has no model API of its own: its models are reached through Azure OpenAI.'),
            'mark' => 'other', 'models' => array(),
            'terms' => 'Azure OpenAI does not use what is sent to train models; it is processed in the region of your resource.',
            'terms_url' => 'https://learn.microsoft.com/legal/cognitive-services/openai/data-privacy',
        ),
        'deepseek' => array(
            'name' => 'DeepSeek', 'base' => 'https://api.deepseek.com/v1', 'key' => true, 'header' => 'bearer', 'http' => false,
            'tokens' => 'max_tokens', 'model_hint' => 'deepseek-flash',
            // Its models think unless told not to, and refuse a forced
            // choice while they do.
            'tools' => true, 'pictures' => array('url', 'data'), 'files' => '', 'forced' => false, 'parallel' => false,
            'think' => array('reasoning_effort' => 'high'), 'echo' => array('message' => 'reasoning_content'),
            'names' => array('DeepSeek'),
            'mark' => 'deepseek', 'models' => array('deepseek-'),
            'terms' => 'DeepSeek keeps and processes what is sent on servers in the People\'s Republic of China and may use it to improve its services.',
            'terms_url' => 'https://cdn.deepseek.com/policies/en-US/deepseek-privacy-policy.html',
        ),
        'gemini' => array(
            'name' => 'Google Gemini', 'base' => 'https://generativelanguage.googleapis.com/v1beta/openai', 'key' => true, 'header' => 'bearer', 'http' => false,
            'tokens' => 'max_tokens', 'model_hint' => 'gemini-3.8-flash',
            'tools' => true, 'pictures' => array('data'), 'files' => '', 'forced' => true, 'parallel' => false,
            'think' => array('reasoning_effort' => 'high'), 'echo' => array('call' => 'extra_content'),
            'names' => array('Gemini', 'Google Gemini', 'Google AI'),
            'mark' => 'gemini', 'models' => array('gemini-'),
            'terms' => 'On the free tier Google may use what is sent to improve its products and people may read it; with billing turned on it does not.',
            'terms_url' => 'https://aistudio.google.com/docs/terms',
        ),
        'mistral' => array(
            'name' => 'Mistral', 'base' => 'https://api.mistral.ai/v1', 'key' => true, 'header' => 'bearer', 'http' => false,
            'tokens' => 'max_tokens', 'model_hint' => 'mistral-medium-latest',
            'tools' => true, 'pictures' => array('url', 'data'), 'files' => 'document_url', 'forced' => true, 'parallel' => true,
            'think' => array('reasoning_effort' => 'high'),
            'names' => array('Mistral', 'Mistral AI', 'Le Chat', 'Mistral Vibe'), 'known' => 'Le Chat',
            'mark' => 'mistral', 'models' => array('mistral-', 'ministral-', 'magistral-', 'mixtral-', 'codestral-', 'devstral-', 'pixtral-', 'voxtral-', 'open-mistral-', 'open-mixtral-'),
            'terms' => 'In its free mode Mistral may use what is sent to train its models; you can opt out there and on pay-as-you-go.',
            'terms_url' => 'https://help.mistral.ai/en/articles/347617-do-you-use-my-user-data-to-train-your-artificial-intelligence-models',
        ),
        'openai' => array(
            'name' => 'OpenAI', 'base' => 'https://api.openai.com/v1', 'key' => true, 'header' => 'bearer', 'http' => false,
            'tokens' => 'max_completion_tokens', 'model_hint' => 'gpt-5.4-mini',
            'tools' => true, 'pictures' => array('url', 'data'), 'files' => 'file', 'tools_api' => 'responses', 'forced' => true, 'parallel' => true,
            'think' => array('reasoning' => array('effort' => 'high')),
            'names' => array('OpenAI', 'ChatGPT', 'GPT'), 'known' => 'ChatGPT',
            'mark' => 'chatgpt', 'models' => array('gpt-', 'chatgpt-', 'o1-', 'o3-', 'o4-', 'codex-'),
            'terms' => 'OpenAI does not train on what is sent through its API unless you opt in, and keeps it up to 30 days for abuse monitoring.',
            'terms_url' => 'https://openai.com/enterprise-privacy/',
        ),
        'openrouter' => array(
            'name' => 'OpenRouter', 'base' => 'https://openrouter.ai/api/v1', 'key' => true, 'header' => 'bearer', 'http' => false,
            'tokens' => 'max_tokens', 'model_hint' => 'openai/gpt-5.4-mini',
            'tools' => true, 'pictures' => array('url', 'data'), 'files' => 'file', 'forced' => true, 'parallel' => true,
            'think' => array('reasoning' => array('effort' => 'high')), 'echo' => array('message' => 'reasoning_details'),
            'names' => array('OpenRouter'),
            'mark' => 'other', 'models' => array(),
            'terms' => 'OpenRouter keeps no prompts unless you opt in, but passes them to the model\'s provider, whose own policy applies; its privacy settings can leave out providers that train on them.',
            'terms_url' => 'https://openrouter.ai/docs/features/privacy-and-logging',
        ),
        'perplexity' => array(
            'name' => 'Perplexity', 'base' => 'https://api.perplexity.ai/orchestrator/v1', 'key' => true, 'header' => 'bearer', 'http' => false,
            'tokens' => 'max_completion_tokens', 'model_hint' => 'google/gemini-3.8-flash',
            'tools' => true, 'pictures' => array('url', 'data'), 'files' => 'file', 'forced' => true, 'parallel' => true,
            'think' => array('reasoning_effort' => 'high'),
            'names' => array('Perplexity', 'Sonar'),
            'mark' => 'other', 'models' => array(),
            'terms' => 'Perplexity does not train on what is sent through its API, but passes it to the model\'s provider, whose own terms apply too; both may keep it for a while.',
            'terms_url' => 'https://docs.perplexity.ai/docs/resources/privacy-security',
        ),
        'xai' => array(
            'name' => 'xAI (Grok)', 'base' => 'https://api.grok.com/v1', 'key' => true, 'header' => 'bearer', 'http' => false,
            'tokens' => 'max_completion_tokens', 'model_hint' => 'grok-4.7',
            'tools' => true, 'pictures' => array('url', 'data'), 'files' => '', 'tools_api' => 'responses', 'forced' => true, 'parallel' => true,
            'think' => array('reasoning' => array('effort' => 'high')),
            'names' => array('Grok', 'xAI'),
            'mark' => 'grok', 'models' => array('grok-'),
            'terms' => 'xAI does not train on what is sent through its API unless you allow it, and deletes it after 30 days; it does not promise the region it is processed in.',
            'terms_url' => 'https://docs.grok.com/developers/faq/security',
        ),
        'custom' => array(
            'name' => 'Custom address', 'base' => '', 'base_example' => 'http://localhost:11434/v1', 'key' => false, 'header' => 'bearer', 'http' => true,
            'tokens' => 'max_tokens', 'model_hint' => 'llama3.1',
            // Nothing is known of the server: it is called as any chat API,
            // and gets a picture in the one form a local server takes.
            'tools' => true, 'pictures' => array('data'), 'files' => 'file', 'forced' => true, 'parallel' => false,
            'names' => array('Ollama', 'LM Studio', 'vLLM'), 'known' => 'Ollama, LM Studio',
            'mark' => 'local', 'models' => array(),
            'terms' => 'What is sent goes to the address given here: its own terms apply, the site knows nothing more of them.',
            'terms_url' => '',
        ),
    );
}

/**
 * What a provider's API can do, for every feature that asks. Pure.
 *
 * tools: its models call tools. pictures: the forms it takes a picture in,
 * url (an address) and data (the picture itself, as a data URL).
 * files: the part it takes a PDF in, '' for none. typed_address: each
 * assistant gives the address. api: the API it is called by, chat, anthropic or responses (ws_model_api()). tools_api: the API
 * its models call tools through, the same as api. forced:
 * tool_choice "required" may be sent. parallel: parallel_tool_calls may be
 * sent. think: the body's fields for "Think deeply", none when the provider
 * names none. echo: the answer's fields sent back, by message and call.
 *
 * @param string $provider
 * @return array of the marks; an unknown provider can do nothing
 */
function ws_model_marks($provider)
{
    $providers = ws_model_providers();
    $row = $providers[(string) $provider] ?? null;
    $api = ws_model_api($provider);

    return array(
        'tools'         => $row ? $row['tools'] : false,
        'pictures'      => $row ? $row['pictures'] : array(),
        'files'         => $row ? $row['files'] : '',
        'typed_address' => $row ? ($row['base'] === '') : false,
        'api'           => $api,
        'tools_api'     => $row['tools_api'] ?? $api,
        'forced'        => $row ? $row['forced'] : false,
        'parallel'      => $row ? $row['parallel'] : false,
        'think'         => $row['think'] ?? array(),
        'echo'          => ($row['echo'] ?? array()) + array('message' => '', 'call' => ''),
    );
}

/**
 * A name as two spellings of it are compared: small letters and digits
 * alone, so "Le Chat", "le-chat" and "@LeChat" are one. Pure.
 *
 * @param string $name
 * @return string
 */
function ws_model_name_plain($name)
{
    // The dotless i of a Turkish keyboard's "GEMINI" written small.
    $name = str_replace("\u{0131}", 'i', mb_strtolower((string) $name, 'UTF-8'));

    return (string) preg_replace('/[^a-z0-9]+/', '', $name);
}

/**
 * The provider a person means by the name they typed (ChatGPT, Le Chat,
 * Grok), read from the rows' names. "Claude" is none: it is an assistant of
 * its own. Pure.
 *
 * @param string $typed
 * @return array|null provider, name (as the list writes it), note (an
 *                    English sentence to translate when the name is no
 *                    provider of its own, else ''); null for any other name
 */
function ws_model_provider_named($typed)
{
    $plain = ws_model_name_plain($typed);

    if ($plain === '') {
        return null;
    }

    foreach (ws_model_providers() as $id => $provider) {
        foreach ($provider['names'] as $name) {
            if (ws_model_name_plain($name) !== $plain) {
                continue;
            }

            $note = '';

            foreach ($provider['name_notes'] ?? array() as $part => $sentence) {
                if (strpos($plain, $part) !== false) {
                    $note = $sentence;
                }
            }

            return array('provider' => $id, 'name' => $name, 'note' => $note);
        }
    }

    return null;
}

/**
 * The sentence a person reads before a channel's words go to the
 * assistant: which provider receives them and what it does with them.
 * In English, translated where it is drawn. Pure.
 *
 * @param string $provider
 * @return string '' for an unknown provider
 */
function ws_model_provider_terms($provider)
{
    $providers = ws_model_providers();

    return isset($providers[$provider]) ? $providers[$provider]['terms'] : '';
}

/**
 * A provider's name as the card shows it: the brand, or "Custom address"
 * translated.
 *
 * @param string $provider
 * @return string
 */
function ws_model_provider_name($provider)
{
    if ($provider === 'custom') {
        return lang('Custom address');
    }

    $providers = ws_model_providers();

    return isset($providers[$provider]) ? $providers[$provider]['name'] : (string) $provider;
}

/**
 * The address a chat call goes to: the provider's base, or the one given,
 * with /chat/completions after it. An address given that already ends in
 * /chat/completions is kept as it is. Pure.
 *
 * @param string $provider
 * @param string $base the address given ('' for a provider with a fixed one)
 * @param string $path /chat/completions or /models
 * @return string
 */
function ws_model_endpoint($provider, $base, $path = '/chat/completions')
{
    $providers = ws_model_providers();
    $fixed = isset($providers[$provider]) ? $providers[$provider]['base'] : '';
    $base = trim(($fixed !== '') ? $fixed : (string) $base);

    // A query given with the address (Azure's ?api-version=) goes after the
    // path, never before it.
    $query = '';
    $mark = strpos($base, '?');

    if ($mark !== false) {
        $query = substr($base, $mark);
        $base = substr($base, 0, $mark);
    }

    $base = rtrim($base, '/');

    if (substr($base, -17) === '/chat/completions') {
        $base = substr($base, 0, -17);
    }

    // Anthropic's Messages API and a Responses API answer the chat call at
    // their own path; the model list keeps the path /models.
    if ($path === '/chat/completions') {
        $paths = array('anthropic' => '/messages', 'responses' => '/responses');
        $path = $paths[ws_model_api($provider)] ?? $path;
    }

    return $base . $path . $query;
}

/**
 * The shape of a provider's API: chat (OpenAI's chat completions, which
 * Pinegrap AI's loop writes and reads), anthropic (the Messages API) or
 * responses (the Responses API, model_responses.php). The last holds for
 * every call of the provider, with tools or without: the card's test then
 * tries the way the work goes, and the last answer of a request reads the
 * same conversation its tool rounds wrote. Pure.
 *
 * @param string $provider
 * @return string
 */
function ws_model_api($provider)
{
    $providers = ws_model_providers();

    if (($providers[$provider]['tools_api'] ?? '') === 'responses') {
        return 'responses';
    }

    return (isset($providers[$provider]['api']) && ($providers[$provider]['api'] === 'anthropic')) ? 'anthropic' : 'chat';
}

/**
 * Whose items a turn's kept items are (ws_model_responses_items()): the
 * provider and the model, as only the same model reads its reasoning. Pure.
 *
 * @param string $provider
 * @param string $model
 * @return string
 */
function ws_model_items_by($provider, $model)
{
    return (string) $provider . '|' . (string) $model;
}

/**
 * A body without the items an earlier turn kept for a Responses API
 * (model_items on its messages); any other body as it came. Pure.
 *
 * @param array $payload
 * @return array
 */
function ws_model_without_items($payload)
{
    foreach (is_array($payload['messages'] ?? null) ? $payload['messages'] : array() as $at => $message) {
        if (isset($message['model_items'])) {
            unset($payload['messages'][$at]['model_items']);
        }
    }

    return $payload;
}

/**
 * The headers of a call, the key included when there is one. Pure.
 *
 * @param string $provider
 * @param string $key the key, opened
 * @return string[]
 */
function ws_model_headers($provider, $key)
{
    $providers = ws_model_providers();
    $headers = array('Accept: application/json', 'Content-Type: application/json');
    $key = trim((string) $key);

    // Anthropic reads the key from x-api-key, never a bearer, and wants the
    // API version named; 2026-10-21 refuses temperature, which
    // ws_model_anthropic_request() leaves out.
    if (ws_model_api($provider) === 'anthropic') {
        $headers[] = 'anthropic-version: ' . WS_MODEL_ANTHROPIC_VERSION;

        if ($key !== '') {
            $headers[] = 'x-api-key: ' . $key;
        }

        return $headers;
    }

    if ($key !== '') {
        $headers[] = 'Authorization: Bearer ' . $key;

        if (isset($providers[$provider]) && ($providers[$provider]['header'] === 'api-key')) {
            $headers[] = 'api-key: ' . $key;
        }
    }

    return $headers;
}

/**
 * Pinegrap AI's call body made fit for another API: the model is the
 * assistant's, reasoning_effort goes (a model that does not reason refuses
 * it), the token limit takes the name the API reads, and a forced tool
 * choice becomes auto where the API refuses it. For Anthropic and for a
 * Responses API the whole body is written as their request. With "Think
 * deeply" the provider's own fields for it are added, and room to think. Pure.
 *
 * @param string $provider
 * @param string $model
 * @param array  $payload as ws_ai_step() writes it
 * @param bool   $think   asked with "Think deeply"
 * @return array
 */
function ws_model_payload($provider, $model, $payload, $think = false)
{
    $providers = ws_model_providers();
    $payload = (array) $payload;
    $payload['model'] = (string) $model;
    unset($payload['reasoning_effort']);
    $fields = $think ? ws_model_marks($provider)['think'] : array();

    if ($fields && isset($payload['max_tokens'])) {
        $payload['max_tokens'] += WS_MODEL_THINK_ROOM;
    }

    if (array_filter(array_column((array) ($payload['messages'] ?? array()), 'content'), 'is_array')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/model_pictures.php');
        $payload = ws_model_parts_fit($payload, ws_model_marks($provider));
    }

    if (ws_model_api($provider) === 'anthropic') {
        return array_merge(ws_model_anthropic_request($payload), $fields);
    }

    if (ws_model_api($provider) === 'responses') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/model_responses.php');

        return array_merge(ws_model_responses_request($payload, ws_model_items_by($provider, $model), ws_model_marks($provider)), $fields);
    }

    $payload = array_merge(ws_model_without_items($payload), $fields);

    if (isset($payload['max_tokens']) && isset($providers[$provider]) && ($providers[$provider]['tokens'] === 'max_completion_tokens')) {
        $payload['max_completion_tokens'] = $payload['max_tokens'];
        unset($payload['max_tokens']);
    }

    if ((($payload['tool_choice'] ?? '') === 'required') && !ws_model_marks($provider)['forced']) {
        $payload['tool_choice'] = 'auto';
    }

    return $payload;
}

/**
 * A chat completions body (as ws_ai_step() and ws_ai_final() write it)
 * written as an Anthropic Messages API request: the system messages go to
 * the top-level system; an assistant's tool_calls become tool_use blocks and
 * tool messages tool_result blocks in one user message; messages of the
 * same role in a row are joined, as the API wants the roles to alternate
 * and the first to be the user's; tools become name, description and
 * input_schema; tool_choice required becomes auto (the newest models refuse
 * any, and Pinegrap AI's prompt already asks for a tool), none stays;
 * temperature, top_p and stream go (the API version refuses sampling
 * settings; the call is never streamed); max_tokens is required.
 *
 * A body with no tools whose history holds tool calls (ws_ai_final()) gets
 * those calls and their answers as plain text, so the request never
 * depends on tool definitions it does not send. The request carries
 * Anthropic's cache marks (ws_model_anthropic_cache_marks()). Pure.
 *
 * @param array $payload a chat completions body, model set
 * @return array
 */
function ws_model_anthropic_request($payload)
{
    $tools = array();

    foreach ((isset($payload['tools']) && is_array($payload['tools'])) ? $payload['tools'] : array() as $tool) {
        $function = (isset($tool['function']) && is_array($tool['function'])) ? $tool['function'] : (array) $tool;

        if (!isset($function['name']) || ((string) $function['name'] === '')) {
            continue;
        }

        $schema = (isset($function['parameters']) && is_array($function['parameters']) && ($function['parameters'] !== array())) ? $function['parameters'] : array('type' => 'object');

        if (!isset($schema['type'])) {
            $schema['type'] = 'object';
        }

        if (isset($schema['properties']) && ($schema['properties'] === array())) {
            $schema['properties'] = new stdClass();
        }

        $one = array('name' => (string) $function['name'], 'input_schema' => $schema);

        if (isset($function['description']) && ((string) $function['description'] !== '')) {
            $one['description'] = (string) $function['description'];
        }

        $tools[] = $one;
    }

    $with_tools = ($tools !== array());
    $system = array();
    $messages = array();

    foreach ((isset($payload['messages']) && is_array($payload['messages'])) ? $payload['messages'] : array() as $message) {
        $role = (string) ($message['role'] ?? '');
        $text = ws_model_anthropic_text($message['content'] ?? '');

        if ($role === 'system') {
            if ($text !== '') {
                $system[] = $text;
            }

            continue;
        }

        $blocks = array();

        if ($role === 'tool') {
            $role = 'user';
            $id = ws_model_anthropic_id($message['tool_call_id'] ?? '');

            if ($with_tools) {
                $blocks[] = array('type' => 'tool_result', 'tool_use_id' => $id, 'content' => ($text !== '') ? $text : '(empty)');
            } else {
                $blocks[] = array('type' => 'text', 'text' => 'Tool answer (' . $id . "):\n" . (($text !== '') ? $text : '(empty)'));
            }
        } elseif ($role === 'assistant') {
            if ($text !== '') {
                $blocks[] = array('type' => 'text', 'text' => $text);
            }

            foreach ((isset($message['tool_calls']) && is_array($message['tool_calls'])) ? $message['tool_calls'] : array() as $call) {
                $function = (isset($call['function']) && is_array($call['function'])) ? $call['function'] : array();
                $name = (string) ($function['name'] ?? '');
                $arguments = $function['arguments'] ?? '';
                $arguments = is_string($arguments) ? $arguments : (string) json_encode($arguments, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                $id = ws_model_anthropic_id($call['id'] ?? '');

                if ($with_tools) {
                    $blocks[] = array('type' => 'tool_use', 'id' => $id, 'name' => $name, 'input' => ws_model_anthropic_input($arguments));
                } else {
                    $blocks[] = array('type' => 'text', 'text' => 'Tool call ' . $id . ': ' . $name . ' ' . $arguments);
                }
            }
        } else {
            $role = 'user';

            if (is_array($message['content'] ?? null)) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/model_pictures.php');
                $blocks = ws_model_anthropic_blocks($message['content']);
            } elseif ($text !== '') {
                $blocks[] = array('type' => 'text', 'text' => $text);
            }
        }

        if ($blocks === array()) {
            continue;
        }

        $last = count($messages) - 1;

        if (($last >= 0) && ($messages[$last]['role'] === $role)) {
            $messages[$last]['content'] = ws_model_anthropic_join($messages[$last]['content'], $blocks);
        } else {
            $messages[] = array('role' => $role, 'content' => $blocks);
        }
    }

    if (($messages === array()) || ($messages[0]['role'] !== 'user')) {
        array_unshift($messages, array('role' => 'user', 'content' => array(array('type' => 'text', 'text' => 'Continue.'))));
    }

    $out = array(
        'model'      => (string) ($payload['model'] ?? ''),
        'max_tokens' => (isset($payload['max_tokens']) && ((int) $payload['max_tokens'] > 0)) ? (int) $payload['max_tokens'] : WS_MODEL_ANTHROPIC_MAX_TOKENS,
        'messages'   => $messages,
    );

    if ($system !== array()) {
        $out['system'] = implode("\n\n", $system);
    }

    if ($with_tools) {
        $out['tools'] = $tools;
        $choice = $payload['tool_choice'] ?? 'auto';
        $out['tool_choice'] = array('type' => ($choice === 'none') ? 'none' : 'auto');
    }

    return ws_model_anthropic_cache_marks($out);
}

/**
 * Anthropic's prompt cache marks on a Messages request: the last tool, the
 * end of the system text, and the last block of the message before the
 * newest, three of the four the API takes. Anthropic caches only up to a
 * mark, in the order tools, system, messages; the newest message is left
 * out as it is the one that changes from one request to the next (the
 * request itself, or the tool answers just read), while what stands
 * before it is sent again by the next request of the talk or the loop.
 *
 * A mark goes only where the request's start up to it is long enough to be
 * cached (WS_MODEL_ANTHROPIC_CACHE_MIN, guessed from its characters), so a
 * short request, like a call for one word, goes out unmarked. The system text
 * becomes one text block when it is marked, as a mark sits on a block.
 * Pure.
 *
 * @param array $request a Messages request as ws_model_anthropic_request() writes it
 * @return array
 */
function ws_model_anthropic_cache_marks($request)
{
    $mark = array('type' => 'ephemeral');
    $chars = 0;

    if (isset($request['tools']) && is_array($request['tools']) && ($request['tools'] !== array())) {
        $chars += ws_model_anthropic_cache_chars($request['tools']);

        if (ws_model_anthropic_cache_long($chars)) {
            $last = count($request['tools']) - 1;
            $request['tools'][$last]['cache_control'] = $mark;
        }
    }

    if (isset($request['system']) && is_string($request['system']) && ($request['system'] !== '')) {
        $chars += mb_strlen($request['system'], 'UTF-8');

        if (ws_model_anthropic_cache_long($chars)) {
            $request['system'] = array(array('type' => 'text', 'text' => $request['system'], 'cache_control' => $mark));
        }
    }

    $messages = (isset($request['messages']) && is_array($request['messages'])) ? $request['messages'] : array();
    $before = count($messages) - 2;

    if ($before >= 0) {
        for ($i = 0; $i <= $before; $i++) {
            $chars += ws_model_anthropic_cache_chars($messages[$i]['content']);
        }

        $blocks = $messages[$before]['content'];

        if (ws_model_anthropic_cache_long($chars) && is_array($blocks) && ($blocks !== array())) {
            $request['messages'][$before]['content'][count($blocks) - 1]['cache_control'] = $mark;
        }
    }

    return $request;
}

/**
 * The characters of a part of a request as it is sent (JSON, Unicode kept),
 * the measure ws_model_anthropic_cache_marks() guesses tokens from. Pure.
 *
 * @param mixed $part
 * @return int
 */
function ws_model_anthropic_cache_chars($part)
{
    $json = json_encode($part, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    return is_string($json) ? mb_strlen($json, 'UTF-8') : 0;
}

/**
 * Whether a request's start of so many characters is long enough for
 * Anthropic to cache. Pure.
 *
 * @param int $chars
 * @return bool
 */
function ws_model_anthropic_cache_long($chars)
{
    return intdiv((int) $chars, WS_MODEL_ANTHROPIC_CACHE_CHARS) >= WS_MODEL_ANTHROPIC_CACHE_MIN;
}

/**
 * Two runs of content blocks of one role joined: tool_result blocks first,
 * as the API wants them at the head of a user message. Pure.
 *
 * @param array $before
 * @param array $after
 * @return array
 */
function ws_model_anthropic_join($before, $after)
{
    $results = array();
    $rest = array();

    foreach (array_merge($before, $after) as $block) {
        if ($block['type'] === 'tool_result') {
            $results[] = $block;
        } else {
            $rest[] = $block;
        }
    }

    return array_merge($results, $rest);
}

/**
 * A chat message's content as text: a string, or the text of its parts.
 * Pure.
 *
 * @param mixed $content
 * @return string
 */
function ws_model_anthropic_text($content)
{
    if (is_array($content)) {
        $texts = array();

        foreach ($content as $part) {
            if (is_array($part) && isset($part['text']) && is_string($part['text'])) {
                $texts[] = $part['text'];
            }
        }

        $content = implode("\n", $texts);
    }

    return is_scalar($content) ? trim((string) $content) : '';
}

/**
 * A tool call's id as Anthropic takes it (letters, digits, _ and -). Pure.
 *
 * @param mixed $id
 * @return string
 */
function ws_model_anthropic_id($id)
{
    $id = preg_replace('/[^A-Za-z0-9_-]/', '_', is_scalar($id) ? (string) $id : '');

    return ($id === '') ? 'call_0' : $id;
}

/**
 * A tool call's JSON arguments as the object a tool_use block holds. Words
 * that are no JSON object are kept under raw_arguments, so the model still
 * sees what it wrote. Pure.
 *
 * @param string $arguments
 * @return object
 */
function ws_model_anthropic_input($arguments)
{
    $arguments = trim((string) $arguments);

    if ($arguments === '') {
        return new stdClass();
    }

    $decoded = json_decode($arguments);

    if ($decoded instanceof stdClass) {
        return $decoded;
    }

    if (is_array($decoded) && ($decoded === array())) {
        return new stdClass();
    }

    $out = new stdClass();
    $out->raw_arguments = $arguments;

    return $out;
}

/**
 * An Anthropic Messages API answer written as the chat completions answer
 * ws_ai_step() reads: choices[0].message with the text blocks as content
 * and the tool_use blocks as tool_calls (arguments as JSON); thinking
 * blocks are left out (they are never sent back, which the API accepts).
 * usage stays as it came (input_tokens, output_tokens and the cache
 * fields, which ws_ai_usage_tokens() reads); stop_reason gives finish_reason. Anything
 * else (an error body) is returned as it came. Pure.
 *
 * @param mixed $json the decoded answer
 * @return mixed
 */
function ws_model_anthropic_answer($json)
{
    if (!is_array($json) || !isset($json['content']) || !is_array($json['content'])) {
        return $json;
    }

    $texts = array();
    $calls = array();

    foreach ($json['content'] as $block) {
        $type = is_array($block) ? (string) ($block['type'] ?? '') : '';

        if (($type === 'text') && isset($block['text']) && is_string($block['text'])) {
            $texts[] = $block['text'];
        } elseif ($type === 'tool_use') {
            $input = $block['input'] ?? array();
            $calls[] = array(
                'id'       => (string) ($block['id'] ?? ''),
                'type'     => 'function',
                'function' => array(
                    'name'      => (string) ($block['name'] ?? ''),
                    'arguments' => (is_array($input) && ($input !== array())) ? (string) json_encode($input, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : '{}',
                ),
            );
        }
    }

    $message = array('role' => 'assistant', 'content' => implode("\n\n", $texts));

    if ($calls !== array()) {
        $message['tool_calls'] = $calls;
    }

    $stop = (string) ($json['stop_reason'] ?? '');
    $finish = array('tool_use' => 'tool_calls', 'max_tokens' => 'length', 'model_context_window_exceeded' => 'length', 'refusal' => 'content_filter');

    $out = array(
        'id'      => (string) ($json['id'] ?? ''),
        'object'  => 'chat.completion',
        'model'   => (string) ($json['model'] ?? ''),
        'choices' => array(array('index' => 0, 'message' => $message, 'finish_reason' => $finish[$stop] ?? 'stop')),
    );

    if (isset($json['usage']) && is_array($json['usage'])) {
        $out['usage'] = $json['usage'];
    }

    return $out;
}

/**
 * The agent a request is for, from ws_ai_requests.agent: the model agent's
 * id, 0 for any other agent. Pure.
 *
 * @param string $agent
 * @return int
 */
function ws_model_agent_id_of($agent)
{
    return preg_match('/^model:([1-9][0-9]{0,9})$/', (string) $agent, $match) ? (int) $match[1] : 0;
}

/**
 * How long a model agent's requests wait after the failures in a row it has
 * had: a minute, doubled each time, an hour at most. Pure.
 *
 * @param int $failures
 * @return int seconds
 */
function ws_model_hold_seconds($failures)
{
    $failures = max(0, (int) $failures);

    if ($failures === 0) {
        return 0;
    }

    return (int) min(WS_MODEL_HOLD_MAX, 60 * pow(2, min($failures - 1, 6)));
}

/**
 * What is wrong with the chat API's address a model assistant is given: ''
 * when nothing is. Only Azure OpenAI and a custom server take one (the
 * others have a fixed address); only a custom server may be plain http (an
 * Ollama server on the local network). Pure.
 *
 * @param string $provider
 * @param string $base
 * @return string
 */
function ws_model_base_problem($provider, $base)
{
    $providers = ws_model_providers();

    if (!isset($providers[$provider])) {
        return lang('Choose the service that answers.');
    }

    if ($providers[$provider]['base'] !== '') {
        return '';
    }

    $base = trim((string) $base);
    $parts = parse_url($base);
    $scheme = is_array($parts) ? strtolower((string) ($parts['scheme'] ?? '')) : '';

    if (!is_array($parts) || ((string) ($parts['host'] ?? '') === '') || (strlen($base) > 500)
        || !(($scheme === 'https') || ($providers[$provider]['http'] && ($scheme === 'http')))) {
        return $providers[$provider]['http']
            ? lang(array('string' => 'Write the address of the chat API, such as {var:1}.', 'vars' => $providers[$provider]['base_example']))
            : lang(array('string' => 'Write the https address of the chat API, such as {var:1}.', 'vars' => $providers[$provider]['base_example']));
    }

    return '';
}

/* ---------------------------------------------------------------------------
   The registry rows
   --------------------------------------------------------------------------- */

/**
 * The model assistants, raw rows (sealed key included), by handle.
 *
 * @return array[]
 */
function ws_model_agents()
{
    if (!ws_agents_ready()) {
        return array();
    }

    return (array) db_items("SELECT * FROM ws_agents WHERE kind = 'model' ORDER BY handle");
}

/**
 * One model assistant's raw row, or null.
 *
 * @param int $id
 * @return array|null
 */
function ws_model_agent_row($id)
{
    if (!ws_agents_ready() || ((int) $id <= 0)) {
        return null;
    }

    $row = db_item("SELECT * FROM ws_agents WHERE id = '" . (int) $id . "' AND kind = 'model'");

    return $row ? (array) $row : null;
}

/**
 * The assistant whose request is being answered now, while ws_ai_step()
 * runs it; null for Pinegrap AI's own requests.
 *
 * @param array|null|false $set a row to hold, null to let go, false to read
 * @return array|null
 */
function ws_model_running($set = false)
{
    static $running = null;

    if ($set !== false) {
        $running = is_array($set) ? $set : null;
    }

    return $running;
}

/**
 * Runs a piece of work with an assistant set running, and puts back what
 * ran before it afterwards, also when the work throws: a caller that
 * catches the fault and goes on must not find the assistant still set, or
 * its next Pinegrap AI call would go to the assistant's API with its key.
 *
 * @param array|null $agent the raw row, null for none
 * @param callable   $work
 * @return mixed what the work returns
 */
function ws_model_run_as($agent, $work)
{
    $before = ws_model_running();
    ws_model_running(is_array($agent) ? $agent : null);

    try {
        return $work();
    } finally {
        ws_model_running($before);
    }
}

/**
 * Pinegrap AI's config as the running assistant has it: its application,
 * its model, no licence hold or error of the gateway's. Pure.
 *
 * @param array $config ws_ai_config()
 * @param array $agent  the raw row
 * @return array
 */
function ws_model_config_over($config, $agent)
{
    $config['enabled'] = true;
    $config['app_id'] = (int) ($agent['app_id'] ?? 0);
    $config['model'] = (string) ($agent['model'] ?? '');
    $config['error'] = '';
    $config['hold_until'] = 0;

    return $config;
}

/**
 * The key a model assistant calls with: a key handed in for a try
 * (key_plain), else its own, else its provider's connection on Connections
 * (pg_ai_connection_key_for()).
 *
 * @param array $agent the raw row
 * @return string '' when there is none to read
 */
function ws_model_agent_key($agent)
{
    if (isset($agent['key_plain'])) {
        return (string) $agent['key_plain'];
    }

    $own = ws_agent_unseal($agent['key_sealed'] ?? '');

    return function_exists('pg_ai_connection_key_for') ? pg_ai_connection_key_for((string) ($agent['provider'] ?? ''), $own) : $own;
}

/**
 * One chat call to a model assistant's API, answered in ws_ai_http()'s shape.
 *
 * @param array  $agent   the raw row
 * @param string $method  GET | POST
 * @param string $path    /chat/completions or /models
 * @param array|null $payload
 * @param int    $timeout
 * @return array http, json, body, headers, errno, error; items when the
 *               next round has to hand the turn back as it came
 *               (ws_model_responses_items())
 */
function ws_model_http($agent, $method, $path, $payload = null, $timeout = 60)
{
    $out = array('http' => 0, 'json' => null, 'body' => '', 'headers' => '', 'errno' => 0, 'error' => '');

    if (!function_exists('curl_init')) {
        $out['error'] = lang('This server cannot make outgoing HTTPS requests (cURL is missing).');
        return $out;
    }

    $provider = (string) $agent['provider'];
    $options = array(
        'response_headers' => true,
        'connect_timeout'  => 8,
        'timeout'          => max(5, (int) $timeout),
        'user_agent'       => 'Pinegrap/' . (defined('VERSION') ? VERSION : '') . ' (workspace-model)',
        'headers'          => ws_model_headers($provider, ws_model_agent_key($agent)),
        'allow_http'       => ($provider === 'custom'),
    );

    $payload = ($method === 'POST') ? ws_model_own_payload((array) $payload, (string) ($agent['name'] ?? '')) : $payload;
    $think = ($method === 'POST') && ws_ai_thinking() && ws_model_marks($provider)['think'];
    $plain = false;
    $out = ws_model_http_once($agent, $method, $path, $payload, $options, $think);

    if (ws_model_api($provider) === 'responses') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/model_responses.php');
    }

    // Asked again without what the provider refused, each thing once and in
    // the order the provider names them.
    while ($method === 'POST') {
        $payload = (array) $payload;

        if ((isset($payload['temperature']) || isset($payload['top_p'])) && ws_model_sampling_refused($out)) {
            // A reasoning model (OpenAI's o-series and gpt-5) refuses the
            // loop's temperature with HTTP 400.
            unset($payload['temperature'], $payload['top_p']);
        } elseif ((ws_model_api($provider) === 'responses') && ws_model_responses_items_refused($out) && (ws_model_without_items($payload) !== $payload)) {
            // Reasoning of an earlier round that the provider can no longer
            // read: the conversation's words and calls alone.
            $payload = ws_model_without_items($payload);
        } elseif ($think && ((int) $out['http'] === 400)) {
            // The provider takes the setting, this model of it may not.
            $think = false;
            $plain = true;
        } else {
            break;
        }

        $out = ws_model_http_once($agent, $method, $path, $payload, $options, $think);
    }

    // Answered without the setting: the answer does not say it was thought
    // through deeply.
    if ($plain && ((int) $out['http'] === 200)) {
        ws_talk_think_drop(ws_ai_usage_request());
        ws_ai_thinking(false);
    }

    return $out;
}

/**
 * An answer of a chat API as ws_ai_step() reads it: content is words. Some
 * APIs answer with a list of pieces when the model thought first; the pieces
 * of text are joined, the thinking is left out. Pure.
 *
 * @param mixed $json the decoded answer
 * @return mixed
 */
function ws_model_chat_answer($json)
{
    $content = is_array($json) ? ($json['choices'][0]['message']['content'] ?? null) : null;

    if (!is_array($content)) {
        return $json;
    }

    $texts = array();

    foreach ($content as $piece) {
        if (is_array($piece) && (($piece['type'] ?? '') === 'text') && is_string($piece['text'] ?? null)) {
            $texts[] = $piece['text'];
        }
    }

    $json['choices'][0]['message']['content'] = implode('', $texts);

    return $json;
}

/**
 * What the running assistant's provider wants back of its model's message
 * or of one of its calls, to be kept with it in the conversation; nothing
 * for Pinegrap AI. Pure but for the running assistant.
 *
 * @param string $part message | call
 * @param mixed  $from the message or the call as it came
 * @return array the field and its value, or none
 */
function ws_model_echo($part, $from)
{
    $running = ws_model_running();
    $field = $running ? ws_model_marks((string) ($running['provider'] ?? ''))['echo'][$part] : '';

    return (($field !== '') && is_array($from) && !empty($from[$field])) ? array($field => $from[$field]) : array();
}

/**
 * Did a model's API refuse the call for its temperature or top_p (HTTP 400
 * naming the setting)? Pure.
 *
 * @param array $response ws_model_http()
 * @return bool
 */
function ws_model_sampling_refused($response)
{
    if ((int) ($response['http'] ?? 0) !== 400) {
        return false;
    }

    $json = is_array($response['json'] ?? null) ? $response['json'] : array();
    $error = (isset($json['error']) && is_array($json['error'])) ? $json['error'] : array();
    $said = strtolower((string) ($error['param'] ?? '') . ' ' . (is_string($error['message'] ?? null) ? $error['message'] : (string) ($response['body'] ?? '')));

    return (strpos($said, 'temperature') !== false) || (strpos($said, 'top_p') !== false);
}

/**
 * One call of ws_model_http(), the body made fit for the assistant's API.
 *
 * @param array      $agent   the raw row
 * @param string     $method  GET | POST
 * @param string     $path    /chat/completions or /models
 * @param array|null $payload
 * @param array      $options pg_curl_run() options, the body left out
 * @param bool       $think   asked with "Think deeply"
 * @return array http, json, body, headers, errno, error
 */
function ws_model_http_once($agent, $method, $path, $payload, $options, $think = false)
{
    $out = array('http' => 0, 'json' => null, 'body' => '', 'headers' => '', 'errno' => 0, 'error' => '');
    $provider = (string) $agent['provider'];

    if ($method === 'POST') {
        $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | (defined('JSON_INVALID_UTF8_SUBSTITUTE') ? JSON_INVALID_UTF8_SUBSTITUTE : 0); // phpcs:ignore PHPCompatibility.Constants.NewConstants.json_invalid_utf8_substituteFound -- guarded by defined()
        $json = json_encode(ws_model_payload($provider, (string) $agent['model'], (array) $payload, $think), $flags);

        if ($json === false) {
            $out['error'] = lang('The request to the model could not be written.');
            return $out;
        }

        $options['body'] = $json;
    }

    $answer = pg_curl_run($method, ws_model_endpoint($provider, (string) $agent['door_url'], $path), $options);

    $out['http'] = $answer['status'];
    $out['errno'] = $answer['errno'];
    $out['error'] = $answer['error'];

    if ($answer['errno'] === 0) {
        $out['headers'] = $answer['headers'];
        $out['body'] = $answer['body'];
        $out['json'] = json_decode($out['body'], true);

        // Pinegrap AI's loop reads chat completions answers.
        if (ws_model_api($provider) === 'anthropic') {
            $out['json'] = ws_model_anthropic_answer($out['json']);
        } elseif ((ws_model_api($provider) === 'responses') && ($method === 'POST')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/model_responses.php');
            $items = ws_model_responses_items($out['json'], ws_model_items_by($provider, (string) $agent['model']));
            $out['json'] = ws_model_responses_answer($out['json']);

            if ($items !== null) {
                $out['items'] = $items;
            }
        } else {
            $out['json'] = ws_model_chat_answer($out['json']);
        }
    }

    return $out;
}

/**
 * What went wrong with a call, in a sentence naming the assistant.
 *
 * @param array $agent
 * @param array $response
 * @return string
 */
function ws_model_http_error($agent, $response)
{
    $name = (string) $agent['name'];
    $http = (int) $response['http'];

    if ($http > 0) {
        $json = is_array($response['json']) ? $response['json'] : array();

        // Gemini's OpenAI-compatible API lists its error: [{"error": {...}}].
        if (!isset($json['error']) && isset($json[0]['error']) && is_array($json[0])) {
            $json = $json[0];
        }

        $said = $json['error']['message'] ?? ($json['error'] ?? '');
        $said = is_string($said) ? mb_substr(trim(ws_model_key_hidden($said, ws_model_agent_key($agent))), 0, 160) : '';

        if (in_array($http, array(401, 403), true)) {
            return lang(array('string' => '{var:1} refused the key (HTTP {var:2}).', 'vars' => array($name, $http))) . (($said !== '') ? ' ' . $said : '');
        }

        // A model its provider does not serve this way: the provider's words
        // are cut shorter, so the advice fits the card's line with them.
        if (ws_model_api((string) ($agent['provider'] ?? '')) === 'responses') {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/model_responses.php');

            if (ws_model_responses_model_refused($http, $json, $said)) {
                $said = trim(mb_substr($said, 0, 90) . ' ' . lang('Choose a model that the provider serves in its Responses API.'));
            }
        }

        // The request itself refused: the sentence its asker reads, first.
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_refusal.php');
        $refused = ws_ai_refusal($response);

        return (($refused !== '') ? ws_ai_refusal_words($name, $refused, $response) : lang(array('string' => '{var:1} answered HTTP {var:2}.', 'vars' => array($name, $http)))) . (($said !== '') ? ' ' . $said : '');
    }

    if ((int) $response['errno'] === 28) {
        return lang(array('string' => '{var:1} did not answer in time.', 'vars' => $name));
    }

    $error = trim(ws_model_key_hidden((string) $response['error'], ws_model_agent_key($agent)));

    return lang(array('string' => '{var:1} could not be reached: {var:2}', 'vars' => array($name, mb_substr(($error !== '') ? $error : '-', 0, 150))));
}

/**
 * A provider's error text with the assistant's key taken out. Some servers
 * (a proxy in front of a model, a custom address) repeat the key they were
 * sent in their error, and the sentence is kept on the agent's row and shown
 * on its card. Pure.
 *
 * @param string $text
 * @param string $key the key, opened
 * @return string
 */
function ws_model_key_hidden($text, $key)
{
    $text = (string) $text;
    $key = trim((string) $key);

    // A key this short is no secret worth a search and would blank out
    // ordinary words.
    if (strlen($key) < 8) {
        return $text;
    }

    return str_replace($key, '[key]', $text);
}

/**
 * The words of a model assistant's answer, with a line after them when they
 * were cut off at the length an answer may have: half an answer otherwise
 * reads as the whole one.
 *
 * @param string $text     the answer's words
 * @param array  $response ws_ai_http()
 * @return string
 */
function ws_model_cut_told($text, $response)
{
    if (!ws_model_running() || ((string) ($response['json']['choices'][0]['finish_reason'] ?? '') !== 'length')) {
        return $text;
    }

    return rtrim((string) $text) . "\n\n" . lang('The answer was cut off here: it reached its length limit.');
}

/**
 * A turn's tool calls, each with an id of its own: one that came without an
 * id, or with the id of a call before it, is given one. Pure.
 *
 * @param array[] $calls the answer's tool_calls
 * @param int     $step
 * @return array[]
 */
function ws_model_call_ids($calls, $step)
{
    $taken = array();

    foreach ($calls as $index => $call) {
        if (!is_array($call)) {
            continue;
        }

        $id = is_scalar($call['id'] ?? null) ? (string) $call['id'] : '';

        if (($id === '') || isset($taken[$id])) {
            $id = 'call_' . (int) $step . '_' . $index;
            $calls[$index]['id'] = $id;
        }

        $taken[$id] = true;
    }

    return $calls;
}

/**
 * What follows an answer of a model assistant without a word or a call.
 * Every further call is paid for: thinking that used up the length is asked
 * once more with more room, an answer the provider withheld is not asked
 * again, and one empty for no reason told is asked twice more. Pinegrap AI's
 * own request goes on as it did.
 *
 * @param array  $state  the conversation; the counts are kept in it
 * @param string $finish the answer's finish_reason
 * @return string '' to ask again, else the ws_ai_loop_sentence() it ends with
 */
function ws_model_nothing_said(&$state, $finish)
{
    if (!ws_model_running()) {
        return '';
    }

    if ($finish === 'content_filter') {
        return 'withheld';
    }

    if ($finish === 'length') {
        if (!empty($state['more_room'])) {
            return 'no_room';
        }

        $state['more_room'] = WS_MODEL_THINK_ROOM;

        return '';
    }

    $state['nothing_said'] = (int) ($state['nothing_said'] ?? 0) + 1;

    return ($state['nothing_said'] > 2) ? 'unfinished' : '';
}

/**
 * A failure sentence of the loop the assistant shares with Pinegrap AI
 * (ws_ai_loop_sentence()), naming the assistant.
 *
 * @param array  $agent the raw row
 * @param string $which unreachable | no_model | undone | unfinished | channel
 * @return string '' for any other
 */
function ws_model_loop_sentence($agent, $which)
{
    $name = (string) $agent['name'];

    switch ((string) $which) {
        case 'unreachable':
            return lang(array('string' => '{var:1} could not be reached or took too long to answer.', 'vars' => $name));

        case 'no_model':
            return lang(array('string' => '{var:1} has no model to answer with.', 'vars' => $name));

        case 'undone':
            return lang(array('string' => '{var:1} could not do it', 'vars' => $name));

        case 'unfinished':
            return lang(array('string' => '{var:1} could not finish the answer.', 'vars' => $name));

        case 'no_room':
            return lang(array('string' => '{var:1} used up the length of its answer before it wrote anything. Ask for less at once, or choose another model for it.', 'vars' => $name));

        case 'withheld':
            return lang(array('string' => 'The model provider of {var:1} withheld the answer to this request.', 'vars' => $name));

        case 'channel':
            return lang(array('string' => '{var:1} may not be asked in this channel.', 'vars' => $name));

        case 'task_channel':
            return lang(array('string' => '{var:1} may not be asked in the channel of this task.', 'vars' => $name));
    }

    return '';
}

/**
 * The activity log's sentence for an answer the assistant wrote in a
 * channel: by its @handle, in the words an application agent's answer is
 * logged with (ws_api_agent_request_answer()).
 *
 * @param array $agent   the raw row
 * @param array $channel the channel or discussion the answer was written in
 * @return string
 */
function ws_model_log_answered($agent, $channel)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_names.php');

    return ws_channel_log_answered('@' . $agent['handle'], $channel, lang(array('string' => '@{var:1} answered a request in #{var:2}', 'vars' => array((string) $agent['handle'], (string) $channel['name']))));
}

/**
 * What the model is told, in the running assistant's own place. The loop's
 * tools and refusals are written for Pinegrap AI and speak of its
 * application, its row in Site Settings and its talk; for a model assistant
 * each of them is its own. A sentence about what only Pinegrap AI does (a
 * flow's boxes) is left as it is. Pure.
 *
 * @param mixed  $told a text, or an array whose texts are read
 * @param string $name the assistant's name
 * @return mixed
 */
function ws_model_own_words($told, $name)
{
    if (is_array($told)) {
        foreach ($told as $key => $value) {
            $told[$key] = ws_model_own_words($value, $name);
        }

        return $told;
    }

    if (!is_string($told) || (strpos($told, 'Pinegrap AI') === false)) {
        return $told;
    }

    return strtr($told, array(
        'Pinegrap AI\'s application lacks'  => 'Your application lacks',
        'within Pinegrap AI\'s permissions' => 'within your permissions',
        // Who writes them is the site's matter: they are not this assistant's.
        'instruction: Pinegrap AI writes the text' => 'instruction: the site writes the text',
        'on the Pinegrap AI row of Site Settings > Assistants and agents' => 'on the row of ' . $name . ' in Site Settings > Assistants and agents',
        'Assistants and agents > Pinegrap AI' => 'Assistants and agents > ' . $name,
    ));
}

/**
 * A call's body with the tools and the standing instruction in the
 * assistant's own words (ws_model_own_words()); the conversation is not
 * touched: what people and the site wrote stays as written. Pure.
 *
 * @param array  $payload
 * @param string $name
 * @return array
 */
function ws_model_own_payload($payload, $name)
{
    if (isset($payload['tools'])) {
        $payload['tools'] = ws_model_own_words($payload['tools'], $name);
    }

    foreach ((array) ($payload['messages'] ?? array()) as $index => $message) {
        if (($message['role'] ?? '') === 'system') {
            $payload['messages'][$index]['content'] = ws_model_own_words($message['content'] ?? '', $name);
        }
    }

    return $payload;
}

/**
 * May a model assistant be asked in a channel, from what is known of the
 * two? Its own row there decides (ws_channel_agents.allowed), as it decides
 * an application agent's answer (ws_api_agent_request_place()): the
 * channel's people added it, so a private channel nobody opened to Pinegrap
 * AI does not keep it out. A channel closed to Pinegrap AI on purpose
 * (ai_access 2) does: closing is the channel manager's
 * (ws_ai_channel_set()), while a row there can be a member's
 * (ws_channel_agent_add_problem(); only a private channel's new agent is
 * its manager's, ws_channel_agent_enter_verdict()), so an answer there
 * would send a closed channel's words to the assistant's provider on a
 * member's word. Nor is it asked in a guest's own room. A channel of the
 * team shared with a guest is judged as unshared: a guest's line asks
 * nobody (ws_agent_after_send()). Pure.
 *
 * @param array|null $channel the channel; for a discussion, the channel it belongs to
 * @param array|null $row     the assistant's ws_channel_agents row where the request was made
 * @return bool
 */
function ws_model_channel_verdict($channel, $row)
{
    if (!is_array($channel) || (($channel['kind'] ?? '') === 'guest')) {
        return false;
    }

    if ((int) ($channel['ai_access'] ?? 0) === 2) {
        return false;
    }

    return is_array($row) && ((int) ($row['allowed'] ?? 0) === 1);
}

/**
 * May this model assistant be asked in this channel
 * (ws_model_channel_verdict())?
 *
 * @param array      $agent   the raw row
 * @param array|null $channel
 * @return bool
 */
function ws_model_channel_allowed($agent, $channel)
{
    if (!is_array($channel)) {
        return false;
    }

    // A person's talk needs no row: it asks its own assistant while that one
    // can be asked, and never another (assistant_talk_ask.php).
    if (($channel['kind'] ?? '') === 'assistant') {
        $value = 'model:' . (int) $agent['id'];

        return ((string) ($channel['assistant'] ?? '') === $value) && ws_talk_assistant_on($value);
    }

    // A discussion follows its channel (threads.php) in what closes it; the
    // assistant's row is the discussion's own, else its channel's
    // (ws_agent_reach_row()).
    $thread = (($channel['kind'] ?? '') === 'thread');
    $place = $thread ? ws_thread_parent_channel($channel) : $channel;

    return ws_model_channel_verdict($place, ws_agent_reach_row($channel, (int) $agent['id']));
}

/**
 * ws_ai_response_problem() for a model assistant: its failures go on its
 * own row, never on Pinegrap AI's licence or hold.
 *
 * @param array $agent
 * @param array $response
 * @param bool  $hold     false: a failure does not hold its requests back
 * @return string '' | format | too_long | refused | error
 */
function ws_model_response_problem($agent, $response, $hold = true)
{
    if (($response['http'] === 200) && isset($response['json']['choices'][0]['message']) && is_array($response['json']['choices'][0]['message'])) {
        if (ws_model_error_clears($agent)) {
            db("UPDATE ws_agents SET door_failures = 0, door_error = '' WHERE id = '" . (int) $agent['id'] . "'");
        }

        return '';
    }

    $body = strtolower((string) $response['body']);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_refusal.php');
    $refused = ws_ai_refusal($response);

    if (($refused !== 'too_long') && ($response['http'] === 400) && ((strpos($body, 'does not match') !== false) || (strpos($body, 'parse') !== false))) {
        return 'format';
    }

    if ($refused !== '') {
        if ($hold) {
            ws_ai_refusal_note($refused, $response, ws_model_http_error($agent, $response), $agent);
        }

        return $refused;
    }

    if ($hold) {
        ws_model_hold($agent, ws_model_http_error($agent, $response));
    }

    return 'error';
}

/**
 * Does an answer have anything to clear on the assistant's row: failures
 * counted, or an error the card shows. The ability test writes its error
 * without counting a failure (ws_model_test_fault()), so the count alone
 * would leave that error under an assistant that answers again. Pure.
 *
 * @param array $agent the raw row: door_failures, door_error
 * @return bool
 */
function ws_model_error_clears($agent)
{
    return ((int) ($agent['door_failures'] ?? 0) > 0) || ((string) ($agent['door_error'] ?? '') !== '');
}

/**
 * Holds a model assistant's requests back after a failed call: the failure
 * counted, its sentence kept, the next try after ws_model_hold_seconds().
 *
 * @param array  $agent
 * @param string $error
 */
function ws_model_hold($agent, $error)
{
    db("UPDATE ws_agents SET door_failures = door_failures + 1, door_error = '" . e(mb_substr((string) $error, 0, 250)) . "',
        door_last_knock = '" . time() . "' WHERE id = '" . (int) $agent['id'] . "'");

    foreach ((array) db_values("SELECT message_id FROM ws_ai_requests WHERE agent = 'model:" . (int) $agent['id'] . "' AND status IN ('queued', 'running')") as $message_id) {
        ws_message_touch($message_id);
    }
}

/**
 * Does a save end a model assistant's hold? Its failures were met with the
 * provider, model, address and key it had; with another of them its waiting
 * requests are tried at once. Pure.
 *
 * @param array|null  $current    ws_agent_shape(), null for a new assistant
 * @param array       $values     provider, model, door_url as they are saved
 * @param string|null $key_sealed the key written, null when kept
 * @return bool
 */
function ws_model_hold_clears($current, $values, $key_sealed)
{
    if (!$current || ((string) ($current['kind'] ?? '') !== 'model')) {
        return false;
    }

    foreach (array('provider', 'model', 'door_url') as $field) {
        if (trim((string) ($current[$field] ?? '')) !== trim((string) ($values[$field] ?? ''))) {
            return true;
        }
    }

    return $key_sealed !== null;
}

/**
 * The held assistants a provider's connection gives the key: those of the
 * provider without a key of their own. Pure.
 *
 * @param string $provider
 * @return string SQL condition on ws_agents
 */
function ws_model_connection_held_where($provider)
{
    return "kind = 'model' AND provider = '" . e((string) $provider) . "' AND door_failures > 0 AND (key_sealed IS NULL OR key_sealed NOT LIKE '%:%')";
}

/**
 * A new key was saved for a provider's connection: the assistants that call
 * with it do not wait out the failures of the one before.
 *
 * @param string $provider
 */
function ws_model_connection_put_right($provider)
{
    if (ws_agents_ready()) {
        db("UPDATE ws_agents SET door_failures = 0, door_error = '' WHERE " . ws_model_connection_held_where($provider));
    }
}

/**
 * What ws_model_agent_lack() reads of many assistants, read once: a key a
 * provider's connection holds and every application's status, so a list
 * costs no query for each assistant.
 *
 * @param array[] $agents raw rows
 * @return array keys (provider => string), apps (application id => status)
 */
function ws_model_agents_read($agents)
{
    $read = array('keys' => array(), 'apps' => array());
    $ids = array();

    foreach ($agents as $agent) {
        $id = (string) $agent['provider'];

        if (!isset($read['keys'][$id])) {
            $read['keys'][$id] = ws_model_agent_key(array('provider' => $id));
        }
        if ((int) $agent['app_id'] > 0) {
            $ids[] = (int) $agent['app_id'];
        }
    }

    if ($ids) {
        foreach ((array) db_items("SELECT id, status FROM api_apps WHERE id IN (" . implode(', ', array_unique($ids)) . ")") as $row) {
            $read['apps'][(int) $row['id']] = (string) $row['status'];
        }
    }

    return $read;
}

/**
 * The first thing a model assistant lacks before it can answer, as a word
 * for code: paused | provider | address | key | app | app_off, '' for
 * nothing.
 *
 * @param array      $agent the raw row
 * @param array|null $read  ws_model_agents_read() for a list, null reads for this one
 * @return string
 */
function ws_model_agent_lack($agent, $read = null)
{
    $read = $read ?: ws_model_agents_read(array($agent));
    $providers = ws_model_providers();
    $provider = $providers[(string) $agent['provider']] ?? null;

    if ((string) $agent['status'] !== 'active') {
        return 'paused';
    }

    if (!$provider) {
        return 'provider';
    }

    if (ws_model_base_problem((string) $agent['provider'], (string) $agent['door_url']) !== '') {
        return 'address';
    }

    // Its own key first (without a provider no connection is read), then the
    // connection's, as ws_model_agent_key() takes them.
    $key = ws_model_agent_key(array('provider' => '') + $agent);

    if (($key === '') && !isset($agent['key_plain'])) {
        $key = $read['keys'][(string) $agent['provider']] ?? '';
    }

    // A server of the site's own may ask for no key; one that was given and does
    // not open is still missed, or the server would be said to refuse it.
    if (($key === '') && ($provider['key'] || (!isset($agent['key_plain']) && ((string) ($agent['key_sealed'] ?? '') !== '')))) {
        return 'key';
    }

    $app = $read['apps'][(int) $agent['app_id']] ?? null;

    if ($app === null) {
        return 'app';
    }

    return ($app === 'active') ? '' : 'app_off';
}

/**
 * What a model assistant still lacks before it can answer: '' when nothing.
 *
 * @param array $agent the raw row
 * @return string
 */
function ws_model_agent_missing($agent)
{
    switch (ws_model_agent_lack($agent)) {
        case 'paused':
            return lang('It is paused.');
        case 'provider':
            return lang('Choose the service that answers.');
        case 'address':
            return lang('Its chat API address is missing.');
        case 'key':
            return lang('Its key is missing or cannot be read on this server any more: paste it again.');
        case 'app':
            return lang('It has no application to write through: open it in Site Settings and save it, and one is made.');
        case 'app_off':
            return lang('The application it writes through is not active.');
    }

    return '';
}

/**
 * Whether a model assistant can be called now: '' when it can, 'missing'
 * while it lacks something (ws_model_agent_missing()), 'held' while it waits
 * out a failed call. ws_model_kick() skips it then; a draft made inside its
 * request asks the same (ws_scheduled_draft_ready(), pg_ai_state()).
 *
 * @param array $agent the raw row
 * @return string '' | missing | held
 */
function ws_model_agent_blocked($agent)
{
    if (ws_model_agent_missing($agent) !== '') {
        return 'missing';
    }

    if (((int) ($agent['door_last_knock'] ?? 0) + ws_model_hold_seconds((int) ($agent['door_failures'] ?? 0))) > time()) {
        return 'held';
    }

    return '';
}

/* ---------------------------------------------------------------------------
   The work
   --------------------------------------------------------------------------- */

/**
 * Did a running request get no answer in time? One whose last call failed
 * hangs in nothing: it waits for its assistant's next try, which
 * ws_model_hold_seconds() puts up to an hour away, and its attempts end it.
 * It is given up after a day, as one never taken up is. Pure.
 *
 * @param array      $row   ws_ai_requests: sent_at, claimed_at
 * @param array|null $agent the raw row, null when it is gone
 * @param int        $now
 * @return bool
 */
function ws_model_request_stale($row, $agent, $now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_carry.php');

    // Nobody has gone on with it: the next carrier does.
    if ($agent && ws_request_waits_carrier($row, $now)) {
        return false;
    }

    $since = max((int) ($row['sent_at'] ?? 0), (int) ($row['claimed_at'] ?? 0));
    $waits = $agent && ((int) ($agent['door_failures'] ?? 0) > 0) && ((int) ($agent['door_last_knock'] ?? 0) >= $since);

    return $since < ((int) $now - ($waits ? WS_AI_QUEUE_TTL : WS_AI_STALE));
}

/**
 * The model assistants' requests gone stale: running too long, or queued
 * for a day.
 */
function ws_model_watchdog()
{
    static $done = false;

    if ($done || !ws_agents_ready() || !ws_ai_schema_ready()) {
        return;
    }

    $done = true;
    $now = time();

    foreach ((array) db_items("SELECT * FROM ws_ai_requests
        WHERE agent LIKE 'model:%' AND status IN ('sent', 'running') AND GREATEST(sent_at, claimed_at) < '" . ($now - WS_AI_STALE) . "'
        LIMIT 50") as $row) {
        $agent = ws_model_agent_row(ws_model_agent_id_of($row['agent']));

        if (!ws_model_request_stale($row, $agent, $now)) {
            continue;
        }

        ws_model_run_as($agent, function () use ($row, $agent) {
            ws_ai_finish_fail($row, lang(array('string' => '{var:1} did not answer in time.', 'vars' => $agent ? (string) $agent['name'] : lang('The assistant'))));
        });
    }

    // One reason for each assistant: what it lacks, such as a key that this
    // server cannot open, is what the reader can put right.
    $expired = ws_model_queue_expired_where($now);

    foreach ((array) db_values("SELECT DISTINCT agent FROM ws_ai_requests WHERE " . $expired . " LIMIT 50") as $value) {
        ws_model_requests_cancel($expired . " AND agent = '" . e($value) . "'", ws_model_expired_text(ws_model_agent_row(ws_model_agent_id_of($value))), false);
    }
}

/**
 * Why a request that waited a day was closed: what its assistant lacks, when
 * it lacks something.
 *
 * @param array|null $agent the raw row, null for one that was removed
 * @return string
 */
function ws_model_expired_text($agent)
{
    $lacks = $agent ? ws_model_agent_missing($agent) : '';

    return lang('The assistant did not take it within a day.') . (($lacks !== '') ? ' ' . $lacks : '');
}

/**
 * The model assistants' requests left queued for a day. Pure.
 *
 * @param int $now
 * @return string SQL condition on ws_ai_requests
 */
function ws_model_queue_expired_where($now)
{
    return "agent LIKE 'model:%' AND status = 'queued' AND created_at < '" . ((int) $now - WS_AI_QUEUE_TTL) . "'";
}

/**
 * Cancels the model assistants' open requests under a condition, each closed
 * as an app agent's expired request is (ws_agent_queue_expire()): the asking
 * message stamped, so the open screens redraw the line under it, and a
 * flow's agent box waiting on it goes on (ws_agent_request_cancel()).
 *
 * @param string $where  SQL condition on ws_ai_requests
 * @param string $reason
 * @param bool   $ended  false for requests nobody took up in time
 */
function ws_model_requests_cancel($where, $reason, $ended = true)
{
    if (!function_exists('ws_agent_request_cancel')) {
        return;
    }

    foreach ((array) db_items("SELECT id, message_id FROM ws_ai_requests WHERE " . $where . " LIMIT 200") as $row) {
        if (!ws_agent_request_cancel((int) $row['id'], $reason, $ended)) {
            continue;
        }

        if ((int) $row['message_id'] > 0) {
            ws_message_touch((int) $row['message_id']);
        }
    }
}

/**
 * Carries the model assistants' waiting requests on, one call at a time per
 * assistant, while the budget lasts. Called beside ws_ai_kick() by the
 * screens waiting and the hourly job.
 *
 * @param int $budget seconds after which no new call is started
 * @return string idle | busy | held | working
 */
function ws_model_kick($budget = WS_AI_BUDGET)
{
    if (!ws_agents_ready() || !ws_ai_schema_ready()) {
        return 'idle';
    }

    ws_model_watchdog();
    ws_agent_waiting_hand_over();

    $waiting = (array) db_values("SELECT DISTINCT agent FROM ws_ai_requests WHERE agent LIKE 'model:%' AND status IN ('queued', 'sent', 'running') LIMIT 20");

    if (empty($waiting)) {
        return 'idle';
    }

    $started = time();
    $status = 'idle';

    foreach ($waiting as $value) {
        $agent = ws_model_agent_row(ws_model_agent_id_of($value));

        if (!$agent) {
            ws_model_requests_cancel("agent = '" . e($value) . "' AND status IN ('queued', 'sent', 'running')", lang('The assistant was removed.'));
            continue;
        }

        $blocked = ws_model_agent_blocked($agent);

        if ($blocked === 'missing') {
            continue;
        }

        if ($blocked === 'held') {
            $status = 'held';
            continue;
        }

        if ((time() - $started) >= $budget) {
            break;
        }

        $status = ws_model_agent_run($agent, max(1, $budget - (time() - $started)));
    }

    return $status;
}

/**
 * One assistant's requests, one call at a time, under its own lock.
 *
 * @param array $agent the raw row
 * @param int   $budget
 * @return string busy | held | working | idle
 */
function ws_model_agent_run($agent, $budget)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/run_lock.php');
    $lock = 'model:' . (int) $agent['id'];

    // Too many requests of the site wait for an assistant already.
    if (!ws_run_slot_take()) {
        return 'busy';
    }

    if (!ws_run_lock_take($lock)) {
        ws_run_slot_leave();

        return 'busy';
    }

    if (function_exists('ignore_user_abort')) {
        pg_ignore_user_abort(true);
    }

    if (function_exists('set_time_limit')) {
        pg_time_limit(ws_ai_call_timeout() + 60);
    }

    // The lock is let go and the running assistant put down also when a step
    // throws: the hourly job and the designer's status call catch it and go
    // on, and every later Pinegrap AI call of that run would otherwise go to
    // this assistant's API with its key and through its application.
    try {
        return ws_model_run_as($agent, function () use ($agent, $budget) {
            return ws_model_agent_steps($agent, $budget);
        });
    } finally {
        ws_run_lock_leave($lock);
        ws_run_slot_leave();
    }
}

/**
 * The steps of one assistant's requests, one call at a time, while the
 * budget lasts; ws_model_agent_run() holds its lock and sets it running.
 *
 * @param array $agent the raw row
 * @param int   $budget
 * @return string held | working | idle
 */
function ws_model_agent_steps($agent, $budget)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_activity.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_answer_model.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_carry.php');

    $value = 'model:' . (int) $agent['id'];
    $started = time();
    $status = 'working';
    $guard = 0;

    do {
        // A request whose message is being edited waits (edit_hold.php).
        $free = (function_exists('ws_edit_hold_free_sql') ? ws_edit_hold_free_sql() : '');
        $row = db_item("SELECT * FROM ws_ai_requests WHERE agent = '" . $value . "' AND status IN ('sent', 'running')" . $free . " ORDER BY id LIMIT 1");

        if (!is_array($row)) {
            $row = db_item("SELECT * FROM ws_ai_requests WHERE agent = '" . $value . "' AND status = 'queued'" . $free . ws_talk_queue_free_sql() . " ORDER BY id LIMIT 1");

            if (!is_array($row)) {
                $status = 'idle';
                break;
            }

            if (!ws_ai_claim($row)) {
                continue;
            }

            $row = ws_ai_request_row($row['id']);
        }

        // An assistant that used its month's tokens takes no further step:
        // the request fails with the sentence that names the limit, or ends
        // with the answer that was sent back for one chain.
        $refusal = ws_agent_token_refusal($agent);

        if ($refusal !== '') {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_chain_apart.php');

            if (!ws_ai_apart_answered($row, $refusal)) {
                ws_ai_finish_fail($row, $refusal);
            }

            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_added.php');
            ws_talk_added_settle((int) $row['id']);
            continue;
        }

        // The answers of this step add their tokens to the request.
        ws_ai_usage_request((int) $row['id']);
        // The answer names the model asked now, whatever is set later.
        ws_answer_model_keep((int) $row['id'], $agent);
        // Asked with "Think deeply": its calls carry the provider's own
        // setting (ws_model_http()). Cleared also when the step throws.
        ws_ai_thinking(ws_talk_think_of($row));
        $began = time();

        try {
            $step = ws_request_carry(function () use ($row) {
                return ws_ai_step(ws_agent_waited_start($row));
            });
        } finally {
            ws_ai_thinking(false);
        }

        ws_request_worked($row, time() - $began);
        ws_ai_usage_request(0);
        // A line that came too late for the closed request is asked now.
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_added.php');
        ws_talk_added_settle((int) $row['id']);

        if ($step === 'held') {
            $status = 'held';
            break;
        }

        // The row is read again: a failure or a success above changed it,
        // and an assistant paused, deleted or left without its key meanwhile
        // takes no next request (ws_model_kick() leaves them alone too).
        $agent = ws_model_agent_row((int) $agent['id']);
        $blocked = $agent ? ws_model_agent_blocked($agent) : 'missing';

        if ($blocked !== '') {
            $status = ($blocked === 'held') ? 'held' : 'idle';
            break;
        }

        ws_model_running($agent);
    } while (((time() - $started) < $budget) && (++$guard < 20));

    return $status;
}

/**
 * Does a request's answer tool take an emoji for the asking message? Only a
 * model assistant's, asked by a channel message: not in a note, on a task,
 * from the Page Design Studio or through an MCP server's alias. Pure.
 *
 * @param array $row ws_ai_requests
 * @return bool
 */
function ws_ai_answer_takes_emoji($row)
{
    return (strpos((string) ($row['agent'] ?? ''), 'model:') === 0) && ((int) ($row['message_id'] ?? 0) > 0)
        && ((int) ($row['note_id'] ?? 0) === 0) && ((int) ($row['task_id'] ?? 0) === 0)
        && ((int) ($row['page_id'] ?? 0) === 0) && ((int) ($row['mcp_server_id'] ?? 0) === 0);
}

/**
 * Does a request's answer tool take conclude? A model assistant's answer
 * that takes an emoji (ws_ai_answer_takes_emoji()), asked in a discussion
 * that is still open. Who asked is checked when it concludes
 * (ws_thread_close_for_agent()).
 *
 * @param array $row ws_ai_requests
 * @return bool
 */
function ws_ai_answer_takes_conclude($row)
{
    if (!ws_ai_answer_takes_emoji($row) || ((int) ($row['channel_id'] ?? 0) <= 0)) {
        return false;
    }

    $channel = ws_channel((int) $row['channel_id']);
    $thread = ws_channel_is_thread($channel) ? ws_thread($channel['id']) : null;

    return $thread && ((int) $thread['closed_at'] === 0);
}

/**
 * Concludes the discussion a model assistant was asked in, once its answer
 * (or its emoji alone, or nothing) closed the request: the same rules and
 * lines as an application agent's conclude.
 *
 * @param array $row ws_ai_requests
 * @return array ok, error
 */
function ws_model_conclude_after($row)
{
    $agent = ws_model_agent_row((int) substr((string) $row['agent'], strlen('model:')));

    return ws_thread_close_for_agent($row, $agent ? (string) $agent['handle'] : 'assistant', false);
}

/**
 * Puts the offer to conclude the discussion under a model assistant's
 * answer once it is written, under the same rule as an application
 * agent's offer (ws_thread_offer_problem()); nothing when it is refused.
 *
 * @param array $row ws_ai_requests
 * @return bool the offer was made
 */
function ws_model_offer_after($row)
{
    $reply_id = (int) db_value("SELECT reply_message_id FROM ws_ai_requests WHERE id = '" . (int) $row['id'] . "'");

    if (($reply_id <= 0) || (ws_thread_offer_problem($row, true) !== '')) {
        return false;
    }

    ws_thread_offer_store($reply_id, (int) $row['channel_id']);

    return true;
}

/**
 * The emoji a model assistant's answer leaves on the asking message, '' when
 * it gave none or one it may not leave (ws_agent_emoji_problem()): a wrong
 * one is dropped, never a reason to fail the answer.
 *
 * @param array  $row   ws_ai_requests
 * @param string $emoji the answer tool's emoji
 * @return string
 */
function ws_model_answer_emoji($row, $emoji)
{
    $emoji = trim((string) $emoji);

    if (($emoji === '') || !ws_ai_answer_takes_emoji($row) || !function_exists('ws_agent_emoji_problem')) {
        return '';
    }

    return (ws_agent_emoji_problem($emoji, ws_message((int) $row['message_id']), (int) ws_ai_config()['app_id']) === '') ? $emoji : '';
}

/**
 * Closes a model assistant's request with an emoji alone, as no_answer with
 * an emoji closes an application agent's: answered with no reply, the eye
 * kept on the asking message and the emoji beside it. With no emoji (an
 * answer that only concludes the discussion) the eye alone stays.
 *
 * @param array  $row   ws_ai_requests
 * @param string $emoji checked by ws_model_answer_emoji()
 */
function ws_model_close_with_emoji($row, $emoji)
{
    $now = time();

    db("UPDATE ws_ai_requests SET status = 'answered', reply_message_id = 0, answered_at = '" . $now . "', error = '', ai_state = NULL
        WHERE id = '" . (int) $row['id'] . "' AND status IN ('queued', 'sent', 'running')");

    if (mysqli_affected_rows(db::$con) < 1) {
        return;
    }

    ws_ai_react((int) $row['message_id'], '👀', true);

    if ((string) $emoji !== '') {
        ws_ai_react((int) $row['message_id'], (string) $emoji, true);
    }

    // A flow's agent box waiting on this request goes on (flow_agent_box.php).
    if (function_exists('ws_step_agent_request_closed')) {
        ws_step_agent_request_closed((int) $row['id']);
    }
}
