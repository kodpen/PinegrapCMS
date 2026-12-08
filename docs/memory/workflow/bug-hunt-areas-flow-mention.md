---
name: bug-hunt-areas-flow-mention
description: Bug hunt of the flow start "when the flow is mentioned in a channel" (flow_mention.php, 2026-12-08): what was read, the Turkish İ/ı fault fixed in PR #14412, what was left and why
---

## What was read?
- `includes/workspace/flow_mention.php` whole, `tests/workspace_flow_mention_test.php`; read only: the `ws_send` case of `actions.php`, `ws_event()`, `ws_events_awaited()`, `ws_events_start()`, `ws_events_rule_matches()` and `ws_events_record_of()` in `watch.php`, the mention check of `ws_flow_anchor_start()` in `flow_anchors.php`, `ws_plain_text()` in `render.php`, `ws_flow_line()` in `flows.php`.
- `flows.php` was held by open PRs (#14390, #14404) and only read; `flow_runs.php` was not needed.

## What was fixed?
- PR #14412: a flow named "İade talebi" was not started by "@iade talebi", nor "Sayım" by "@SAYIM": PHP's caseless match pairs neither İ nor ı with an ASCII letter. `ws_flow_mention_at()` now reads İ, I, i and ı as one letter of the name; test `test_workspace_flow_mention_turkish_i_in_any_case`.

## What was checked and read clean?
- Only the composer's send keeps a mention; a team member only; the one-start-a-minute check reads `{"author_id":N,` at the start of the JSON, and `ws_event()` adds `_depth` only at the end.
- Flow names are kept on one line with single spaces (`ws_flow_line()`), as `ws_plain_text()` writes the message, so a name with spaces matches.
- The rule's JSON holds the key `event`, so `ws_events_start()` reads it; the start asks again that the owner reads the channel.

## What was left, and why?
- A mention inside a thread channel (kind `thread`) of the named channel starts nothing: the box names one channel and refuses thread channels (`ws_flow_mention_refusal()`), as built.
- A mention dropped by the one-a-minute limit or by the owner's lost reach leaves no line for the writer: the memory file of the start says the drop is quiet, as built.
