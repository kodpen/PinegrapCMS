---
name: binned-names-in-workspace
description: Pages, folders and files in the Recycle Bin in the Workspace and in what an assistant is told: own name everywhere, never pgbin_<id>_; which address stays stored, which places still show the raw name
---

## Under which name does the Workspace tell a binned page, folder or file?
- Its own: `pg_row_own_name($name, $id)` around the shown name (`docs/memory/ui/binned-row-name-kept.md`). Symptom before: a card or an assistant's answer read `pgbin_12_about`.
- What an assistant reads: `design.page_name` of a request (`api_claude.php`), the page of a comment and of a campaign (`record_ai_site.php`), a card read back (`ai_cards.php`).
- Change cards and their drawer: the page a comment stands on and the target of a redirect (`ws_assist_up_page_name()`), a new page's template and address (`assist_page_new.php`), a page's folder (`ws_page_reach_show()`).
- Files: one linked in a message (`refs.php`), the picture, design and video cards of a talk, a canvas's own drawing or page file (`file_name` of the part), a file of a mail or forward whose message carries no name.
- Others: the subject of a scheduled e-mail made of a page without a title, `form_name` of `form.submitted` for a submission made in the Workspace.

## Which value stays the stored one?
- The `url` beside a name: the parked address is the one the file is served at. The Site Log's lines too.

## What does a redirect to a binned page say?
- It is refused: "That page is in the Recycle Bin." (`ws_assist_up_target_refusal()`). What is stored is the page's id, never an address.
- A page binned after the change was proposed or written: card and drawer give the address it had and takes back on restore, as the Short Links list and its CSV do.

## Which places still show the raw name?
- The title of a page's change card and the page's old address in it (`ws_change_record_name()` in `changes.php`), the folder kinds (`ai_content_kinds.php`), the external API's own `page_name` and `form_name` (`includes/api/resources/`).

Tests: `tests/workspace_flow_assist_upkeep_test.php`, `tests/binned_row_own_name_test.php` and the tests of the cards.
