---
name: assistant-card-record-binned
description: Apply while the product, stock, product group, page or file is in the Recycle Bin: nothing is written, the card waits and says so, and after a restore Apply works
module: assistant_panel
---

## What does Apply do when the record is in the Recycle Bin?
- Refused with "The product is in the Recycle Bin. Restore it to apply this change." (product group, page, file alike). Nothing is written, the proposal stays `pending` with nobody as its decider, and after a restore Apply works. Before, the press closed it as failed and restoring did not help (issue #22753).
- Architect (2026-12-28): what can be restored keeps its change waiting, what is gone for good closes it at the next press (`assistant-card-record-gone.md`); nothing is written to a record in the bin. The editor's waiting change does the same (`docs/memory/designer/content-proposals-deleted-page.md`).

## Where is it?
- `includes/workspace/change_binned.php`. `ws_change_bin_tables()` goes by the table a kind writes to, so every kind over `page`, `files`, `products` or `product_groups` is held, a new one too.
- `ws_change_binned_refusal()` is asked in `ws_change_apply_record_check()` before the values are compared, as the bin alters some of them (a page's address), which would read as stale. Its answer carries `binned`, on which `ws_change_apply()` lets the card wait.
- A page's title and description had no check at all: `ws_change_check()` now refuses every kind over a page in the bin, when proposed too.

## What does the card say?
- The sentence stands under its rows (`note`, and `binned` for "See the difference") as long as the record is in the bin, read live by `ws_changes_map()`, one query a table; nothing is kept on the row. A refusal kept from "Apply all" or a leave is left out for the same sentence (`ws_talk_cards_refused()`), or it would stand after the restore.
- The channel's card gives its buttons back after a refusal (`workspace.js`): a card that did not change is not drawn again, so they stayed off until a reload.

## What stays as it was?
- A chain stops at its step, with "Try again from here". A delete of a record already in the bin stays failed. A change to many leaves the binned records out.
- A flow's job: the refusal is logged with `waits`, so approvals given before are asked for again; the end of its decision time closes what still waits.

Tests: `tests/workspace_change_binned_test.php`.

Related: docs/memory/workspace/workspace-record-changes.md, docs/memory/workspace/assistant-chain-apply.md, docs/memory/workspace/workspace-flows-assist-picture.md
