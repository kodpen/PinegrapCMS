---
name: model-provider-marks
description: The marks of a model provider's row (tools, pictures, PDFs, typed address, API shape, forced and parallel calls, deep thought), the names people type, the order of the rows
---

## What does a provider's row say beside its address?
- Its marks, read through `ws_model_marks($provider)` (`includes/workspace/model_agents.php`, pure); no code asks for a brand. A new provider is a row of `ws_model_providers()`, of `pg_ai_connection_services()` and of the Connections registry (with its country), its terms read on its own page.
- `tools`: its models call tools. `pictures`: `url` (an address) and/or `data` (the picture itself, a data URL). `files`: the part a PDF goes in (`file`, `document`, `document_url`, '' for none): `model-assistant-pictures.md`. `typed_address`: each assistant gives the address (`base` is ''; `base_example` shows one in the help and the refusal).
- `api`: the API it is called by, `chat`, `anthropic` or `responses`. `tools_api`: written `responses` on a row whose newest models call tools only there (OpenAI, xAI); every call of that provider then goes there.
- `forced`: `tool_choice: required` may be sent; where false `ws_model_payload()` sends `auto`. `parallel`: `parallel_tool_calls` may be sent; nothing sends it yet.
- `think`: the body's fields for "Think deeply", as the provider's page names them for a call with tools; none where it names none. `echo`: what a thinking model's answer wants back with its tool calls, a field of the message or of each call (`ws_model_echo()`).
- True for Gemini's `forced` means "sent as it always was": its page shows only `auto`. False for Gemini's and DeepSeek's `parallel`: their pages do not name it.
- `mark` and `models`: its drawn picture and the beginnings of its models' names: `ui/agent-marks-files.md`.

## Which name leads to which provider?
- `ws_model_provider_named($typed)` (pure): provider, name, note; null for any other name. It compares whole names, small letters and digits alone ("@le-chat" is "Le Chat"), from the rows' `names`.
- "Copilot" leads to Azure OpenAI with an English sentence in `note` (translate it where it is drawn). "Claude" is null: it is an assistant of its own, not a provider.

## In which order are they listed?
- By name, letters compared without case, "Custom address" last; a test holds it. The Connections page lists the same order. A new assistant's form still starts on OpenAI; under Model and Address it shows the chosen provider's example alone.

## What about newest models that call tools only through a Responses API?
- OpenAI and xAI are asked through it whatever the model: `model-assistants-responses.md`.

## What did the providers' pages say? (read 2026-12-26, no call with a key)
- Perplexity: base `/orchestrator/v1`; any unknown body field is a 400; its models are named `google/…`, `openai/…`. xAI: `api.grok.com`; chat completions marked deprecated; `api.x.ai` still answers, so a custom address there is left alone.
- Alibaba Cloud: the address holds the workspace and the region, the key belongs to the region; Qwen models refuse `required`.
- DeepSeek: `required` is a 400 while the model thinks, which is its default. `deepseek-chat` was to end on 2026-07-24: hint `deepseek-flash`.
- Thinking: `reasoning_effort` at DeepSeek, Gemini, Mistral and Perplexity; `reasoning.effort` at OpenRouter, and at OpenAI and xAI through the Responses API; `output_config.effort` at Anthropic, counted in `max_tokens`; `enable_thinking` at Alibaba, some models only streamed. Azure limits or refuses it with tools in chat completions: no `think`.
- DeepSeek wants `reasoning_content` back. Gemini wants its signature back at each step; its page shows only the native field, so `extra_content` on a call is not confirmed.
- Gemini: `gemini-2.5-flash` is routed to another model since 2026-12-01: hint `gemini-3.8-flash`. `gpt-4.1-mini` ends on 2027-01-14.

Tests: `tests/workspace_model_agents_test.php`, `tests/ai_connections_test.php`.
