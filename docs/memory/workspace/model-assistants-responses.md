---
name: model-assistants-responses
description: OpenAI and xAI model assistants are asked through the Responses API: which calls go there, the translation, reasoning handed back, a refused model, what the pages said (2026-12-26)
---

## Which assistants are asked through a Responses API?
- Every call of a provider whose row says `tools_api` `responses` (OpenAI, xAI), whatever the model: `ws_model_api()` answers `responses`, `ws_model_endpoint()` sends `/chat/completions` to `/responses`; `/models` stays. No list of model names. Azure OpenAI, OpenRouter and "Custom address" stay on chat completions.
- Calls without tools go there too: the card's test then tries the way the work goes, and the last answer (`ws_ai_final()`) reads the conversation the tool rounds wrote.
- Why: OpenAI's models from GPT-5.4 on call tools in chat completions only with reasoning off, its newest not at all; xAI marks chat completions deprecated.

## Where is the translation?
- `includes/workspace/model_responses.php`, pure, required only where such a provider is called (`ws_model_payload()`, `ws_model_http_error()`), so no page load carries it.
- Request (`ws_model_responses_request()`): messages in order (`system` stays), `tool_calls` as `function_call`, tool messages as `function_call_output`, `max_tokens` as `max_output_tokens`, `response_format` as `text.format`. `store` is false; nothing is streamed.
- `strict: false` goes with every tool unless it says otherwise: this API reads a missing field as strict, chat completions as not.
- `parallel_tool_calls` goes only when the caller sends it and the `parallel` mark allows it; `required` becomes `auto` where `forced` is false.
- A picture, a file and a text part are written in one place, `ws_model_responses_parts()`.
- Answer (`ws_model_responses_answer()`): chat completions shape; a refusal's words are the content, with `content_filter`; a cut answer ends with `length`; `usage` stays as it came. A `failed` answer has no choices and is told as an error.

## How does a reasoning model get its reasoning back?
- `ws_model_http()` gives `items` (`by`: provider and model, `output`) for an answer with reasoning and calls; `ws_ai_step()` keeps it as `model_items` on the stored turn, in `ws_ai_requests.ai_state`. The next request sends the items as they came, in their order.
- Another provider or model gets the words and calls alone (`ws_model_without_items()`). Reasoning the provider can not read (HTTP 400 naming `encrypted`) is left out and the call made once more; so is a refused temperature, each once and in the order the provider names them (`ws_model_http()`). The request keeps the old items, so each later round of it is refused once and asked again.

## How is "Think deeply" sent there?
- As `reasoning: {effort: high}` (the row's `think`), with `WS_MODEL_THINK_ROOM` more `max_output_tokens`. A model that refuses it is asked without it, in the loop above.
- OpenAI's page advises 25,000 tokens of room at first; the room here is 8000, not tried with a real model.

## What does the card show for a model that is not served there?
- "{name} answered HTTP 404.", the provider's words, then "Choose a model that the provider serves in its Responses API." (`ws_model_responses_model_refused()`, read from the error).

## What did the pages say? (read 2026-12-26, no call with a key)
- OpenAI's model pages list Responses for the older models too (gpt-3.5-turbo, gpt-4, gpt-4o, gpt-4.1, o3-mini, gpt-5). Not for `gpt-4o-search-preview` (calls no tools) and `gpt-audio`; `gpt-5-pro` is served only there.
- With `store: false` reasoning items carry `encrypted_content` unasked at both. OpenAI counts reasoning in `max_output_tokens`, xAI only visible words.
- Not seen on xAI's pages: `strict: false` (it says tools are always strict) and a file sent as data (`file_data`).

Tests: `tests/workspace_model_responses_test.php`, with a stand-in provider (`tests/helpers/model_call_run.php`); it also holds the chat and Anthropic bodies by their sums.
