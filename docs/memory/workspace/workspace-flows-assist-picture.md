---
name: workspace-flows-assist-picture
description: A made picture (m1) or a chosen free photo (p1) in the proposal of a flow's assistant job: which fields take one, when a photo is fetched, a refusal at the apply, Undo, the card
---

## How does a flow's assistant put a picture on a record?
- `propose_change` (also `propose_record`, `propose_page`) takes a made thing's id (`m1`) or a photo as `{source, id}`. Code: `includes/workspace/assist_picture.php`, card `assist_picture_card.php`, tests `tests/workspace_assist_picture_test.php`.
- The gate asks the field's own area as for any other value, never "Pictures and designs".
- The proposal keeps the job's short id alone. A chosen photo becomes `p1` in the job's `config.photos` (source, title, alternative text, credit); it is read once from its source then, not fetched.

## Which fields take one?
- `images` of a product, a new product and a product group (30 at most; the list replaces the old one, so the names it keeps are sent with it); `picture` of a `file` (another picture in its place, name and address stay); `pictures` of a new page (`propose_page` answers `picture_places`, the template's pictures by node).
- `picture` and `pictures` stand under `job` in `ws_change_types()`: only a job's change is offered them, so a talk, an application and Claude's job route are refused.
- An upload field of a record and a stored page's share picture are not wired: they come with the fields `files` and `share_image` of `assistant-chains-census-content.md`. A variant set's rows take none.

## What is an unknown id told?
- An id of another job, another flow or another person, one whose file the person may not open and one that never was get the same sentence (`ws_assist_picture_missing()`). An id is looked up in that one job's config and never read as a name or an address. Ids are known only round one check (`ws_assist_picture_within()`).

## What happens at the apply?
- `ws_change_apply()` lays the pictures after the record's own check and before the write (`ws_assist_pictures_lay()`), with the right of who the flow runs for. A made file is copied into the folder a talk's picture goes to (`assistant-picture-card.md`), a page's into "Photos"; a photo is read and fetched again through the photo sources' guards, 2,560 px at most, its credit in the file's Description.
- The file is taken as it is then, wherever it was moved. Deleted, in the Recycle Bin, closed to the person or no picture any more, a source that is down, a photo whose licence changed: nothing is written, the proposal stays pending and its row says "Not applied yet: …" without a file name. Approvals given before are asked for again.
- One press fetches for 60 seconds; what it fetched is kept and the next press goes on. The file put is noted (`put`), so two proposals with the same picture share one file, unless the source or the copy changed since.
- A photo that must be shown with its credit (Unsplash, `creditRequired`) is refused: a record has no place for it.

## Does Undo work?
- Yes, as for a text field: once applied the change names the real files (or, for a file's picture, the bytes' SHA-1), so the Undo compares and puts back. The file's old picture is kept as a version first; pruned since, the Undo says so. A public copy stays in Files. A new page has no Undo, with pictures or without.
- A new product's Undo compares its pictures and options too (`ws_change_record()`).

## What does the card show?
- On the proposal's row up to three pictures a side, old → new, each new one with its alternative text and credit; the drawer lists all of them. A reader who may not open a made file sees "A picture" with no name and no address. A photo not fetched yet is shown from its source's small copy.
- The decision, the Site Log and who pressed are told "2 pictures put: …" with the credit.

Related: docs/memory/workspace/workspace-flows-assist-made.md, docs/memory/workspace/workspace-flows-assist-applies.md, docs/memory/workspace/assistant-canvas-photos.md
