---
name: pinegrap-ai-claude-parity-steps-2
description: Steps PP4-PP7 of plans/pinegrap-ai-claude-parity.md: writing as proposals or direct, channel tools (pins, summary, notes, question), model and gateway, the parity trial
---

## What does PP4 change?
- Owner (2026-12-20): "yazma doğrudan yapılabilir kritik bir değişiklik değil bu". Pinegrap AI writes what Claude would write directly, within the asker's own rights and the app's scopes, and says what it wrote.
- Each write family of PP1 gets a write tool, or a field of an existing one; `propose_change` stays for what the asker may not write.
- A delete stays a proposal a person applies, until the owner says otherwise.

## What does PP5 change?
- Pins (#17192): `pin_message` / `unpin_message` through `ws_channel_pin_message()`, only when the asking message asks and the asker may pin; the line names Pinegrap AI and the asker. The API's pin routes take only a person's own session (`ws_api_own_words_only()`), so the @Claude routine gets the same rule as a route of its key.

- The channel summary and topic through the channel's own save.
- Notes: a plan or a long explanation as a note of the channel, changed in place, as Claude's instructions say (`workspace/agent-instructions-note-lines.md`).
- The agent question (`ws_channel_tools()` `not_for.assistants`): given when the owner lifts the reason.

## What does PP6 change?
- On the site: the request names its job (channel, talk, design, plain) as it does now.
- At the gateway (platform work, not kept here): the model by job, Haiku for most and Sonnet 5.5 for long design and reasoning jobs, inside the month budget. File parts become document blocks. Web search only on a list of domains.

## What does PP7 change?
- A fixed set of 20 requests on dev, asked of @Claude and @ai: reading, writing, an image, a PDF, a voice message, a canvas, a live page, a pin, a summary.
- A table of what each did. A failure of Pinegrap AI where Claude succeeded becomes an issue.
- Run again before each release that changes either side.
