---
name: late-december-workspace-hunt
description: The Workspace and panel changes of 26-28 December 2026 walked together - what was walked, fixed, read clean and left
---

## What does this hunt cover?
- The changes to `includes/workspace/`, `includes/panel/`, the Workspace scripts and `backend.src.css` landed since 2026-12-26: change cards, chains, bulk cards, a scheduled action's change, the panel frame with the Assistant column. PR #23058.
- The titles of all commits on the most rewritten files were read; their diffs were sampled, not read whole. No live model: answers were stored as the tests store them.

## What was fixed?
- A scheduled action (or a flow's step) that deletes a product put it in the Recycle Bin and then died while it said so: "Cannot access offset of type string on string". The action stayed "running", with no line in the Site Log. The empty side of a deletion is `''`, never a list: `ws_pf_show()` (`bundle_items`) and `ws_ps_show()` (`submit_form_create_fields`, `submit_form_update_fields`) read it as an empty list.
- A bulk card's `set` and `values` wrote HTML and raw reference tags into plain fields, which a single change refuses or words: `ws_bulk_texts()`.
- A chain's step on a record its chain makes was refused for HTML in a plain field only at its own press, with the steps before it written. `ws_change_chain_input()` asks `ws_plain_fields_refusal()` with the proposal.
- A short link's value that its destination type does not use was taken and dropped, while the card said it was written: `ws_ai_content_short_link_unkept()` refuses it.

## What is the pattern?
- A rule added to a single change (`ws_changes_input()`) is missing in a door beside it: bulk (`ws_bulk_input()`), a chain's later step (`ws_change_chain_later()`), scheduled work. Ask for each new rule: which of the three passes it by?
- A function that shows a value is called with the empty side of a deletion or a creation. Try it with `''`, null and an empty list.

## What was found clean?
- One card in a channel, the Assistant column, a job's work card and a task: proposed, edited, applied, undone, dismissed, stale, its record deleted. Card, record, decision message and inbox agree; another person's press is refused.
- A record a scheduled action changed under a waiting card: the card turns stale and writes nothing.
- A chain with a failed step tried again; a job's "Approve all" and "Undo this run" with one record touched since.
- Two presses at the same moment (apply, dismiss, undo, bulk, a chain's step): one wins, one record, one decision message.
- Every kind and field of `ws_change_types()` shown with an empty side: only the three fields above threw.
- Length, decimals, currency text, negatives, empties and required fields: single and bulk answer the same.
- The panel frame at 390, 1280 and 1440 with the column open and closed on the most used screens: no sideways overflow, no script error.

## What is left?
- A bulk card's `generate` texts keep a reference tag raw.
- `ws_plain_field_tags()` does not count `<script>`: it goes into a plain field as text, and pages print it escaped.
- Undo of a task's repeat leaves the due date the repeat set.
- At 1280 with the column open the File Manager's "⋮" wraps alone; at 390 Edit Product's save bar takes three rows.
