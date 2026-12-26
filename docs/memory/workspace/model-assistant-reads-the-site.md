---
name: model-assistant-reads-the-site
description: Which gate a model assistant's reading tools ask: the channel it answers in is judged by its own rule, never by Pinegrap AI's switch as well
---

## Which gate do the reading tools ask for the channel of a request?
- `ws_ai_loop_channel_allowed()` alone, through `ws_report_ai_channel_passes()`. Asking `ws_ai_channel_allowed()` beside it refuses a model assistant in its own talk.
