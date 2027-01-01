---
name: workspace-flows-assist-diff
description: Difference drawer of an assistant job's proposal ("See the difference"): head, field tabs, marked word diff, Why / Where it looked / Rule followed, Edit by a decider
---

## Where is it?
- `includes/workspace/assist_diff.php` (prefix `ws_assist_diff_`, plus `ws_assist_change_edit()`), loaded after `assist_card.php`; routes `ws_assist_diff` and `ws_assist_change_edit` (`includes/workspace/actions.php`, panel actions); the drawer's script in `assets/js/workspace_assist.js` (`openDiff()`); styles `.ws-diff-*` in `assets/css/backend_ws_assist.src.css`; tests `tests/workspace_flow_assist_diff_test.php`. Picture `workspace/flows-assist-drawing/panels/difference.jpg`.

## What opens it?
- "See the difference" (`data-ws-assist="diff"`) on every pending proposal row of the work card (`ws_assist_card_change_row()`, button `diff`); it replaced "View change" and today's change card in a drawer (#13746).
- The drawer is drawn on the server for the reader (`ws_assist_diff()` → head, body, foot markup), like the card; the script only places it and binds `data-ws-diff` buttons. Drawer `#ws-assist-diff`, `min(60rem, 100vw)` wide; under a 36 rem body the two columns stack.

## What does it show?
- Head: the record's title and icon (its ref), "kind · address · last edit DATE, NAME" (address only for a link to the site, `ws_assist_diff_address()`; last edit from `page_timestamp`/`timestamp`… columns, `ws_assist_diff_last_edit()`), pill "Proposal 2 / 3" with previous and next (the job's pending proposals by id; a decided one among all, `ws_assist_diff_place()`).
- A translation has a tab a language instead (`workspace-flows-assist-translations.md`). Else a `pg-seg` tab per changed field with its count of changed places; "On the site now" (the record's current value, the proposal's `from` when it cannot be read) beside "The assistant's proposal". Texts keep paragraphs, markup dropped (`ws_assist_diff_text()`).
- `ws_assist_diff_words()` (pure): word-level LCS after the shared head and tail; a space between two changed words joins them into one place; a middle over `WS_ASSIST_DIFF_CELLS` (4M) word pairs is one block. `<del>` rose, `<ins>` teal.
- "Why:" the change's reason; "Where it looked:" the record_read titles of the record's item plus the memory entries the reader may read; "Rule followed:" the last `rule` log line for the record.
- Foot: "Approve and apply", "Edit", "Dismiss", "Open the record" (the ref's link). "Have the assistant correct it" is AB13's.

## Which proposal do its buttons act on?
- The one drawn. While previous or next is on its way the drawn one stays and "Approve and apply", "Dismiss" and "Edit" mean it; only the answer asked for last is drawn, and "Edit" drops one still coming (`loadDiff(change)`, `diff.change` and `diff.turn`). Before, the buttons acted on the proposal not seen yet.

## Who sees and edits what?
- Readable only to who reads the job's report channel (`ws_assist_diff_context()`); entries are `ws_changes_map()` rewritten by `ws_assist_decide_entries()`, so the buttons follow the card's row. A kind the reader may not read shows no values, no notes and no Edit.
- Edit: who may approve it (`can_apply`), while pending, before any approval, on a text, long, e-mail, int or decimal field of the change (`ws_assist_diff_edit_refusal()`). The value goes through `ws_change_value()`, replaces `to` in `ws_ai_changes.fields` (`AND status = 'pending'`), and logs `edited` (change, field, by). No schema change.
- An approved change with an `edited` line reads "Edited and approved by X" on the card (`ws_assist_diff_edited_ids()`); the job record says "The proposal was edited".

## Where does the rule come from?
- `propose_change` takes an optional `rule` (the memory entry's title, `WS_ASSIST_RULE_MAX` 160 chars); a proposal that passes logs `rule` (record_type, record_id, rule); the record says "Rule followed".
