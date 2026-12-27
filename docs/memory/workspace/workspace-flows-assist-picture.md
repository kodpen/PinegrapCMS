---
name: workspace-flows-assist-picture
description: A made picture (m1) in the proposal of a flow's assistant job: which fields take it, the refusals, the public copy at the apply, a chain's step, Undo, what the card says
---

## How does a flow's assistant put a picture on a record?
- `images` of `propose_change` (one field, several fields, a chain's step) and of `propose_record` takes the id of a picture or design the job made (`m1`), for a product, a new product and a product group. Code: `includes/workspace/assist_picture.php`, tests `tests/workspace_assist_picture_test.php`.
- The list replaces the old one: the file names it keeps are sent with it, 30 at most, the main picture first.
- The gate asks the field's own area as for any other value, never "Pictures and designs". The proposal keeps the short id alone.
- Not yet: a chosen free photo (refused in words), a file's picture, a new page's pictures, a record's upload field, a page's share picture; the full card with thumbnails. A worked form of the first three is in the history of #21583 (commit 64b477304).

## What is an unknown id told?
- An id of another job, another flow or another person, one whose file the person may not open and one that never was get the same sentence (`ws_assist_picture_missing()`). An id is looked up in that one job's config and never read as a name or an address. Ids are known only round one check (`ws_assist_picture_within()`), so a talk, an application and Claude's job route are refused. An id given to a text field is refused.

## What happens at the apply?
- `ws_change_apply()` lays the pictures after the record's own check and before the write (`ws_assist_pictures_lay()`), with the right of who the flow runs for: the made file is copied into the folder a talk's picture goes to (`assistant-picture-card.md`).
- The file is taken as it is then, wherever it was moved. Deleted, in the Recycle Bin, closed to the person or no picture any more: nothing is written, the proposal stays pending and its row says "Not applied yet: …" without a file name. Approvals given before are asked for again (`ws_assist_approvals_of()`).
- In a chain the step fails instead and stops the chain there (`assistant-chain-apply.md`); the steps after it are untouched and "again" checks it anew.
- The file put is noted on the made thing (`put`), so two proposals with the same picture share one public file, unless the source or the copy changed since.

## Does Undo work?
- Yes, as for a text field: once applied the change names the real files. The public copy stays in Files.
- A new product is compared with its pictures and options too (`ws_change_record()`); before, the Undo of one made with them was always refused.

## What does the card say?
- The row and "See the difference" name the pictures: a made file by its name for who may open it, else "A picture". The decision, the Site Log and who pressed are told "2 pictures put: …".

Related: docs/memory/workspace/workspace-flows-assist-made.md, docs/memory/workspace/workspace-flows-assist-applies.md, docs/memory/workspace/assistant-chain-apply.md
