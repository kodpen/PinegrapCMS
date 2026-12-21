---
name: workspace-flows-assist-page-new
description: New page area of the assistant box (AB26, #13993): kinds page_new and page_publish, tool propose_page, the template page, always a draft, "May publish" and gate line seven, the drawer
---

## Where is it?
- `includes/workspace/assist_page_new.php` (prefix `ws_assist_pn_`, writers `ws_change_write_page_new()` and `ws_change_write_page_publish()`), loaded by `assist_areas.php`; tests `tests/workspace_flow_assist_page_new_test.php`. Pictures `diff-newpage`, `permissions`, `ready-flows`. Area `page_new` "New page", narrowed to a folder.

## What is the new page?
- A copy of the box's template page (key `template`, a page id, chosen on the New page row of the Permissions tab; offered: visual design pages outside the drafts and the Recycle Bin, in a folder the person opens). No template: the tool answers that and nothing is proposed.
- The assistant writes words only: `texts` {"<node id>:<field>": words} for the template's text places (`ws_assist_pn_places()`, the page text area's `ws_assist_pt_words()`); a key not a place, an empty text or changed tags, links or `{var:N}` values are refused (`ws_assist_pn_texts()`). A place left out keeps the template's words.
- A drafted article's body place may change markup: `workspace-ai-post-pages.md`.
- A form: the block of the form's page is copied into a new shared component with `form_source` existing and `form_id` the form's page (`ws_assist_pn_form_block()`), so fields and records stay the form's. It replaces the template's Custom Form block where it stood, else goes at the end. A template whose block owns its page's form needs a form named.
- Made by the design save (`pg_designer_save_page()`, `ws_assist_pn_draft_fields()`): `page_draft` 1, never home, the template's design, the address from `address` or the title (`ws_assist_fn_address()`, `-2`… when taken). A draft is out of the site, the site map and search; it returns to the proposal's folder when published. No SQL of its own on page.
- At write a job's change must name its box's template (the change in hand, `ws_assist_up_in_hand()`), whichever tool proposed it.

## How is it published?
- Box key `publish` "May publish" ("puts the draft on the site"), default off, a switch under the area rows above "Changes that cannot be undone".
- Off: `propose_page` with `publish` true is refused; the drawer's "Publishing:" says a person publishes it. Gate line seven (`ws_assist_gate_answer()` facts `publishes`, `may_publish`): `page_publish` is propose at most while off.
- On and asked: once the draft is made, its writer stores a second change `page_publish` {published: true} for the page under the same request and card, checked by `ws_changes_input()`; the gate applies it at once where the job may, else it waits for a person. Write: `pg_page_draft_move()` to the folder the draft returns to.
- With the area narrowed to a folder, a draft (in the Drafts folder) is outside it: its publishing waits for a person.

## Who applies, how is it undone?
- A full designer (`pg_designer_is_full()`), a made page's folder theirs to edit; the proposal's folder must be one they may add pages to.
- `page_new` undo bins the draft (`pg_recycle_page()`); a page already on the site is refused. `page_publish` undo takes the page back to the drafts.

## What does the drawer show?
- `ws_assist_pn_diff()`, in `ws_assist_diff()`: title, "New page · /<address> · opens as a draft", pill "New"; "The page's content" (texts, the first bold, "and N more texts", "Form · <name>") beside "Page information" (Template, Title, Meta description: N characters, "In search: off (draft)"); "Publishing:", why, where it looked, the rule; foot "Approve and open the draft", "Edit" (title, meta description), "Dismiss", once applied "made as a draft" and the `open` link.
- Undone: meta "Undone", no link; the page is in the Recycle Bin.

## What else came with it?
- The ninth ready flow `assist_event_page`: `workspace-flows-assist-ready.md`. A box saved before gets `page_new` at propose, so it still reads as "Content editor".
