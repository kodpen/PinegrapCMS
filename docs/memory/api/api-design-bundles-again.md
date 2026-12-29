---
name: api-design-bundles-again
description: The release bundle API after the first answer: POST /design/bundles/{id}/try-again and /pages/{page_id}/carried-over, their 409 codes, and the fields changes, live_state, tried_again_in, notes
module: page_bundles_again
---

## Which routes?
- `POST /design/bundles/{id}/try-again`: the Bundles screen's "Try again". 201 with the new bundle, 200 with the one made before; 409 `bundle_state` unless reverted, `bundle_empty` with the reasons when no page can go along.
- `POST /design/bundles/{id}/pages/{page_id}/carried-over` with `live_state`: "I have carried the changes over". Changed again since it was read: 409 `bundle_changed_since`; the live page gone: `bundle_page_refused`; not a waiting replacement: 404. Nothing left to answer is 200.
- Both under `design:write`, with a dry run, and MCP tools as every route; the assistant's own list holds them as owed (`ai_parity_writes.php`).

## Which fields?
- `DesignBundlePage`, only while `changed_since` is true, else null: `live_state` (to send back), `compare_revision` (what the copy was made from), `changes` (`DesignBundleChange`: user, `changed_at`, `parts`, `revision_no`, null for a change without a revision).
- `DesignBundle`: `tried_again_in` (the later bundle, one read only, null in the list) and `notes`: what a take-back or a second try says about its drafts, a sentence each, null in every other answer.

## How is a copy of a live page made without a panel session?
- A copy of a live page (`live_page_id`) is made by `duplicate_page()` with the application's owner named as `person`; it asked the panel session before, and the call answered a redirect to the sign-in (#23503). Never set `sessionuserid` for it: the request would leave a signed-in session.

Related: docs/memory/api/api-design-bundles.md, docs/memory/designer/release-bundle-try-again.md, docs/memory/designer/release-bundle-carried-over.md
