---
name: ai-connections-hunt
description: Bug hunt of the AI provider connections (2026-12-19): OpenRouter's Save and try, invisible spaces around a pasted key, the Disconnect warning; what read clean
module: ai_connections
---

## What was fixed?
- OpenRouter's "Save and try" said "OpenRouter accepted the key." for any key: its GET /models answers 200 without a valid key. It now asks GET /key, 401 for a wrong key (`pg_ai_connection_try_path()`). Checked 2026-12-19: OpenAI, Anthropic, Mistral, DeepSeek answer 401 on /models; Gemini 400 "Please pass a valid API key", shown as an error.
- A key pasted with an invisible character at its edge was refused as "The key is 8 to 512 characters without spaces." with no space visible. `pg_ai_connection_key_clean()` drops at the edges only: white space, the non-breaking and other Unicode spaces, zero-width characters, the byte order mark, the soft hyphen U+00AD, the direction marks U+200E/U+200F and U+061C, and the bidi controls U+202A–U+202E and U+2066–U+2069.
- A key copied from a right-to-left page kept its direction mark at the edge and was still refused, until the marks, bidi controls and soft hyphen joined the edge set (PR #16642).
- Inside the key nothing is removed: `pg_ai_connection_key_shape_ok()` takes printable ASCII only, so a space or any of those characters inside is refused, never silently changed.
- Disconnect's warning named only the assistants, while OpenAI's key also serves the voice message transcripts: it now reads "the assistants and features without a key of their own stop".

## What read clean?
- Page gate: a provider's row and page are skipped without Site Settings › Assistants and agents (`$rows` filter), so `?service=openai` by address opens nothing; writes need that category and Workspace role 0 (`connections_ai_may_manage()`), after `validate_token_field()`.
- The key is never shown back (empty password field, "Stored. Leave empty to keep it."), never logged (Site Log names the provider only); provider error text is cut to 160 characters and escaped, and the providers mask the key in it.
- Provider change on the assistants' form drops the old own key; a typed key for a connected provider is not stored; no key and no connection refuses on `provider`.
- "Use the connection's key" (assistant or voice) acts only when the connection is ready and the row belongs to the page's provider.
- Turkish: every string of the page and the feature block resolves (`check_lang.php`).

## What was left?
- Azure OpenAI: one connection key for every Azure assistant; an assistant on a second Azure resource cannot type its own key. A behaviour of the design (address per assistant, key per connection), not changed here.
- The screen was not opened on a sandbox: the fixes change no layout, only the confirm text.
