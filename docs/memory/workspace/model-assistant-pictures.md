---
name: model-assistant-pictures
description: Pictures and PDFs sent to a model assistant: the form each provider takes, when a picture is shown, what is said in place of one not taken, what the providers' pages say
---

## When is a model assistant shown a picture?
- Once it passed the picture job of its ability test (`ws_ai_vision()` asks `ws_model_test_passed('model:<id>', 'pictures')`): channel attachments, the screen and a canvas draft then go to it. An assistant tested before that job existed is shown none until its new test (`model-assistant-test.md`).
- A PDF read with `read_file` does not wait for that job: it went to them before it.

## Where is the form decided?
- The loop writes chat completions parts (`image_url` with a data URL, `file`). `ws_model_payload()` reads `includes/workspace/model_pictures.php` only when a message's content is a list of parts, and fits them to the row's marks `pictures` and `files`.
- Anthropic gets `image` and `document` blocks, OpenAI and xAI `input_image` (`model_responses.php`), Mistral a PDF as `document_url`. Azure OpenAI, OpenRouter, Perplexity and Custom address are sent the parts as the loop wrote them.
- Before #21461 Anthropic's request dropped both without a word, and the model answered as if nothing had been attached.

## What does the model hear about one its provider does not take?
- `files` is '': `read_file` refuses a PDF ("Your service takes no PDF ...") and asks it to say so. A part already in the conversation (the assistant was changed meanwhile), or a picture type Anthropic refuses, becomes a text: "... could not be shown to you."

## What did the providers' pages say? (read 2026-12-26, no call with a key)
- PDF itself, as base64: Anthropic (`document`; 600 pages, 100 under a 1M context; no encrypted file), OpenAI (`input_file`; 50 MB together), OpenRouter (any model; one that reads no files natively goes through `mistral-ocr`, 2 dollars per 1,000 pages), Mistral (`document_url` takes a data URI), Perplexity (a `file` part with `file_data`; PDF not named).
- No PDF itself: Alibaba Cloud (refused in words), DeepSeek and xAI (only a file uploaded first, or for xAI a public address), Gemini's OpenAI-shaped API (names none). Uploading first is not built: it leaves a copy with the provider.
- Azure's pages name PDFs for its Responses API alone; it is called by chat completions and is sent the `file` part as before.
- Pictures: all take a data URL of a JPEG or PNG, which is all the loop sends (1568 px at most, 4 a request). Gemini's page shows no plain address. DeepSeek's vision is `deepseek-flash`.

## What was not tried?
- No real provider: the bodies are held by tests against the pages.

Tests: `tests/workspace_model_pictures_test.php`, `tests/workspace_model_test_run_test.php`.
