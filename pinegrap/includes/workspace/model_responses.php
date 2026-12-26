<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the Responses API of a model assistant's provider. Pinegrap
 * AI's loop writes and reads chat completions; a provider whose row says
 * tools_api responses is asked through its Responses API, and this file
 * translates the request, the answer and what a tool round has to hand back
 * (reasoning items). Read by model_agents.php only when such a provider is
 * called. Every function here is pure.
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
 * A chat completions body (as ws_ai_step() and ws_ai_final() write it)
 * written as a Responses request: messages become input items in their
 * order, an assistant's tool_calls function_call items and tool messages
 * function_call_output items; a tool loses its "function" wrapper;
 * max_tokens becomes max_output_tokens and response_format text.format.
 *
 * store is false, so the provider keeps no conversation; what a reasoning
 * model needs back in the next round travels in the messages (model_items,
 * ws_model_responses_items()) and is sent as it came to the same provider
 * and model. The call is never streamed.
 *
 * @param array $payload a chat completions body, model set
 * @param string $by     ws_model_items_by() of this call
 * @param array  $marks  ws_model_marks(): forced, parallel
 * @return array
 */
function ws_model_responses_request($payload, $by, $marks)
{
    $input = array();

    foreach ((isset($payload['messages']) && is_array($payload['messages'])) ? $payload['messages'] : array() as $message) {
        if (!is_array($message)) {
            continue;
        }

        foreach (ws_model_responses_input($message, $by) as $item) {
            $input[] = $item;
        }
    }

    $out = array('model' => (string) ($payload['model'] ?? ''), 'input' => $input, 'store' => false);
    $tools = ws_model_responses_tools($payload['tools'] ?? null);

    if ($tools !== array()) {
        $out['tools'] = $tools;

        if (isset($payload['tool_choice'])) {
            $out['tool_choice'] = ws_model_responses_choice($payload['tool_choice'], !empty($marks['forced']));
        }

        // Older reasoning models refuse the field, so it goes only when the
        // caller asked for it.
        if (isset($payload['parallel_tool_calls']) && !empty($marks['parallel'])) {
            $out['parallel_tool_calls'] = (bool) $payload['parallel_tool_calls'];
        }
    }

    if (isset($payload['max_tokens']) && ((int) $payload['max_tokens'] > 0)) {
        $out['max_output_tokens'] = (int) $payload['max_tokens'];
    }

    foreach (array('temperature', 'top_p') as $setting) {
        if (isset($payload[$setting])) {
            $out[$setting] = $payload[$setting];
        }
    }

    $format = ws_model_responses_format($payload['response_format'] ?? null);

    if ($format !== null) {
        $out['text'] = array('format' => $format);
    }

    return $out;
}

/**
 * One chat message as the input items it becomes.
 *
 * @param array  $message
 * @param string $by ws_model_items_by() of the call
 * @return array[]
 */
function ws_model_responses_input($message, $by)
{
    $role = (string) ($message['role'] ?? '');
    $content = $message['content'] ?? '';

    if ($role === 'tool') {
        return array(array(
            'type'    => 'function_call_output',
            'call_id' => ws_model_responses_call_id($message['tool_call_id'] ?? ''),
            'output'  => is_array($content) ? ws_model_responses_parts($content) : (string) $content,
        ));
    }

    if ($role !== 'assistant') {
        $content = is_array($content) ? ws_model_responses_parts($content) : (string) $content;

        return (($content === '') || ($content === array())) ? array() : array(array('role' => ($role === '') ? 'user' : $role, 'content' => $content));
    }

    $items = array();
    $known = array();
    $kept = $message['model_items'] ?? null;

    // The provider's own items of that turn, for the model that wrote them:
    // another model can not read its reasoning and refuses it.
    if (is_array($kept) && (($kept['by'] ?? '') === $by) && is_array($kept['output'] ?? null)) {
        foreach ($kept['output'] as $item) {
            $items[] = $item;

            if (($item['type'] ?? '') === 'function_call') {
                $known[] = (string) ($item['call_id'] ?? '');
            }
        }
    } else {
        // An assistant's parts are output_text in this API: its words go as
        // one text.
        if (is_array($content)) {
            $content = implode("\n", array_filter(array_column($content, 'text'), 'is_string'));
        }

        if ((string) $content !== '') {
            $items[] = array('role' => 'assistant', 'content' => (string) $content);
        }
    }

    foreach ((isset($message['tool_calls']) && is_array($message['tool_calls'])) ? $message['tool_calls'] : array() as $call) {
        $id = ws_model_responses_call_id($call['id'] ?? '');

        // Calls the loop read out of the model's words are not among its
        // items, and their answers need them.
        if (in_array($id, $known, true)) {
            continue;
        }

        $items[] = array(
            'type'      => 'function_call',
            'call_id'   => $id,
            'name'      => (string) ($call['function']['name'] ?? ''),
            'arguments' => ws_model_responses_arguments($call['function']['arguments'] ?? ''),
        );
    }

    return $items;
}

/**
 * The parts of a message's content as this API names them: text, a picture
 * (an address or a data URL) and a file. The one place a picture's shape is
 * written.
 *
 * @param array $parts chat completions parts
 * @return array[]
 */
function ws_model_responses_parts($parts)
{
    $out = array();

    foreach ($parts as $part) {
        $type = is_array($part) ? (string) ($part['type'] ?? '') : '';

        if (($type === 'text') && is_string($part['text'] ?? null) && ($part['text'] !== '')) {
            $out[] = array('type' => 'input_text', 'text' => $part['text']);
        } elseif ($type === 'image_url') {
            $image = $part['image_url'] ?? '';
            $one = array('type' => 'input_image', 'image_url' => (string) (is_array($image) ? ($image['url'] ?? '') : $image));

            if (is_array($image) && isset($image['detail'])) {
                $one['detail'] = (string) $image['detail'];
            }

            $out[] = $one;
        } elseif (($type === 'file') && is_array($part['file'] ?? null)) {
            $out[] = array('type' => 'input_file') + array_intersect_key($part['file'], array('filename' => 1, 'file_data' => 1, 'file_id' => 1));
        }
    }

    return $out;
}

/**
 * Chat completions tools as this API lists them.
 *
 * @param mixed $tools
 * @return array[]
 */
function ws_model_responses_tools($tools)
{
    $out = array();

    foreach (is_array($tools) ? $tools : array() as $tool) {
        $function = (isset($tool['function']) && is_array($tool['function'])) ? $tool['function'] : array();

        if ((string) ($function['name'] ?? '') === '') {
            continue;
        }

        $schema = (isset($function['parameters']) && is_array($function['parameters']) && ($function['parameters'] !== array())) ? $function['parameters'] : array('type' => 'object', 'properties' => array());

        // An empty PHP list would be written as [], which is no object.
        if (isset($schema['properties']) && ($schema['properties'] === array())) {
            $schema['properties'] = new stdClass();
        }

        $one = array('type' => 'function', 'name' => (string) $function['name']);

        if ((string) ($function['description'] ?? '') !== '') {
            $one['description'] = (string) $function['description'];
        }

        $one['parameters'] = $schema;
        // Chat completions reads a tool without the field as not strict, this
        // API as strict, which makes every optional field a required one.
        $one['strict'] = !empty($function['strict']);
        $out[] = $one;
    }

    return $out;
}

/**
 * A tool choice as this API writes it: the words are the same, one named
 * function loses its wrapper. A provider that refuses a forced choice gets
 * auto.
 *
 * @param mixed $choice none | auto | required | {type: function, function: {name}}
 * @param bool  $forced may a call be forced?
 * @return string|array
 */
function ws_model_responses_choice($choice, $forced)
{
    if (is_array($choice)) {
        $name = (string) ($choice['function']['name'] ?? '');

        return ($forced && ($name !== '')) ? array('type' => 'function', 'name' => $name) : 'auto';
    }

    return (($choice === 'required') && !$forced) ? 'auto' : (string) $choice;
}

/**
 * A response_format as text.format.
 *
 * @param mixed $format {type: json_schema, json_schema: {name, schema, strict}} or {type}
 * @return array|null null when none is asked for
 */
function ws_model_responses_format($format)
{
    if (!is_array($format) || !isset($format['type'])) {
        return null;
    }

    if (($format['type'] === 'json_schema') && is_array($format['json_schema'] ?? null)) {
        return array('type' => 'json_schema') + $format['json_schema'];
    }

    return array('type' => (string) $format['type']);
}

/**
 * A call's id, never empty: this API refuses an empty one.
 *
 * @param mixed $id
 * @return string
 */
function ws_model_responses_call_id($id)
{
    $id = is_scalar($id) ? (string) $id : '';

    return ($id === '') ? 'call_0' : $id;
}

/**
 * A call's arguments as sent back: the JSON object the model wrote, {} for
 * anything else.
 *
 * @param mixed $arguments
 * @return string
 */
function ws_model_responses_arguments($arguments)
{
    return (is_string($arguments) && is_array(json_decode($arguments, true))) ? $arguments : '{}';
}

/**
 * A Responses answer written as the chat completions answer ws_ai_step()
 * reads: the words (or the refusal) as content, function_call items as
 * tool_calls under their call_id; an answer cut at its length limit ends
 * with length, a filtered or refused one with content_filter. usage stays as
 * it came (ws_ai_usage_tokens() reads it). An error body, and an answer the
 * provider marks failed, are returned without choices, so the caller tells
 * them as errors.
 *
 * @param mixed $json the decoded answer
 * @return mixed
 */
function ws_model_responses_answer($json)
{
    if (!is_array($json) || !isset($json['output']) || !is_array($json['output']) || in_array($json['status'] ?? '', array('failed', 'cancelled'), true)) {
        return $json;
    }

    $texts = array();
    $refused = false;
    $calls = array();

    foreach ($json['output'] as $item) {
        $type = is_array($item) ? (string) ($item['type'] ?? '') : '';

        if (($type === 'message') && is_array($item['content'] ?? null)) {
            foreach ($item['content'] as $part) {
                if (is_string($part['text'] ?? null)) {
                    $texts[] = $part['text'];
                } elseif (is_string($part['refusal'] ?? null)) {
                    $texts[] = $part['refusal'];
                    $refused = true;
                }
            }
        } elseif ($type === 'function_call') {
            $calls[] = array(
                'id'       => ws_model_responses_call_id($item['call_id'] ?? ($item['id'] ?? '')),
                'type'     => 'function',
                'function' => array('name' => (string) ($item['name'] ?? ''), 'arguments' => is_string($item['arguments'] ?? null) ? $item['arguments'] : ''),
            );
        }
    }

    $message = array('role' => 'assistant', 'content' => implode("\n\n", $texts));

    if ($calls !== array()) {
        $message['tool_calls'] = $calls;
    }

    $finish = ($calls !== array()) ? 'tool_calls' : 'stop';

    if (($json['status'] ?? '') === 'incomplete') {
        $finish = (($json['incomplete_details']['reason'] ?? '') === 'content_filter') ? 'content_filter' : 'length';
    } elseif ($refused) {
        $finish = 'content_filter';
    }

    $out = array(
        'id'      => (string) ($json['id'] ?? ''),
        'object'  => 'chat.completion',
        'model'   => (string) ($json['model'] ?? ''),
        'choices' => array(array('index' => 0, 'message' => $message, 'finish_reason' => $finish)),
    );

    if (isset($json['usage']) && is_array($json['usage'])) {
        $out['usage'] = $json['usage'];
    }

    return $out;
}

/**
 * The items of an answer that calls tools, as the next round has to hand
 * them back beside the tools' answers: reasoning (sealed by the provider,
 * read by nobody here), words and calls, in their order and as they came.
 *
 * Nothing is kept for an answer without calls or reasoning, which the chat
 * messages carry whole, nor when a reasoning item came without its sealed
 * content: the provider stored nothing, so it could not find the item.
 *
 * @param mixed  $json the decoded answer, before ws_model_responses_answer()
 * @param string $by   ws_model_items_by() of the call
 * @return array|null by, output
 */
function ws_model_responses_items($json, $by)
{
    $out = array();
    $reasons = false;
    $calls = false;

    foreach ((is_array($json) && is_array($json['output'] ?? null)) ? $json['output'] : array() as $item) {
        $type = is_array($item) ? (string) ($item['type'] ?? '') : '';

        if (!in_array($type, array('reasoning', 'message', 'function_call'), true)) {
            continue;
        }

        // A field answered as null is refused in some of the items sent.
        $item = array_filter($item, function ($value) {
            return $value !== null;
        });

        if ($type === 'reasoning') {
            if ((string) ($item['encrypted_content'] ?? '') === '') {
                return null;
            }

            $reasons = true;
        } elseif ($type === 'function_call') {
            $item['arguments'] = ws_model_responses_arguments($item['arguments'] ?? '');
            $calls = true;
        }

        $out[] = $item;
    }

    return ($reasons && $calls) ? array('by' => (string) $by, 'output' => $out) : null;
}

/**
 * Did the API refuse the call for the reasoning handed back (its key was
 * changed between two rounds, or the seal has run out)?
 *
 * @param array $response ws_model_http()
 * @return bool
 */
function ws_model_responses_items_refused($response)
{
    return ((int) ($response['http'] ?? 0) === 400) && (stripos((string) ($response['body'] ?? ''), 'encrypted') !== false);
}

/**
 * Is an error about the model itself: unknown to the provider, or not
 * served by its Responses API? Read from the error, never from a list of
 * models.
 *
 * @param int    $http
 * @param array  $json the error body
 * @param string $said the provider's words
 * @return bool
 */
function ws_model_responses_model_refused($http, $json, $said)
{
    if (!in_array((int) $http, array(400, 404), true)) {
        return false;
    }

    $error = is_array($json['error'] ?? null) ? $json['error'] : array();

    return ((int) $http === 404) || (($error['param'] ?? '') === 'model') || (($error['code'] ?? '') === 'model_not_found')
        || (preg_match('/\bmodel\b.*\b(not found|not supported|not exist)\b/i', (string) $said) === 1);
}
