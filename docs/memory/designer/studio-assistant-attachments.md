---
name: studio-assistant-attachments
description: The Assistant tab's "+" menu (SA4, #14966): Upload a file into the design's folder, Choose a file, Choose a folder (the picker's folder mode), chips, what a request keeps and tells of each
module: designer_ai_attach
---

## What does the "+" of the writing box open?
- "Upload a file" (Ctrl+U anywhere in the tab), "Choose a file" (several at once), "Choose a folder"; board B1 of `studio-assistant-drawing.md`. Code: `designer_ai.js` (`attach()`, `upload()`, `drawChips()`), look in "ASSISTANT TAB" of `style_designer.css`.
- The "+" is drawn only where the screen printed the picker (`window.pgPicker`); Upload only with `#pg_picker_config`'s endpoint and token. Its label is "Add a file or folder": the key "Attach" reads "Sabitleme" (pinning) in Turkish.
- At most `PG_DESIGN_AI_ATTACH_MAX` (6) chips a request; more says "A request carries at most {n} files and folders.", also when a pick or an upload of several files goes past the room left (the rest is not added). A chip already in the box takes no room (`attachTake()`).

## Where does "Upload a file" store the file?
- `ai_attach_folder` (`pg_design_ai_attach_folder()`): a folder directly under the top folder named after the page's design (`style.style_name`), found by that name outside the Recycle Bin, else made, public so a placed picture shows to visitors (as a template's pictures folder). Refused when the person may not edit it.
- Only a public folder of that name counts as found (`pg_design_ai_attach_pick_folder()`, `pg_public_folder_ids()`); a private one of that name is passed over and a public one made. Also for "Photos" (`site_photos.php`, `site_banner.php`). Why: a placed picture from a private folder did not show to visitors.
- The file then goes through the picker's own upload (`picker.php?kind=file&request=upload`), so the File Manager's type, size and name rules hold. A chip shows "Uploading…" and Send waits until it is done.

## How are Choose a file and Choose a folder picked?
- The picker: `pgPicker.open({kind: 'file', multiple: true})`, and `pgPicker.open({kind: 'file', folders: true})` for a folder.
- The picker's folder mode (`folders: true`, `pg_picker.js`): title "Choose a folder", Choose takes the open folder (not All, Recently used or search results) and resolves `{folder, text, path}`; the footer shows the folder, its path and file count, the hint "Open a folder to choose it.".
- Each pick is checked at once by `ai_attach_check` and becomes a chip: a picture with its small picture, a folder with "· {n} files".

## What decides what may be attached?
- `pg_design_ai_attach_resolve()`, at the chip and again at Send: a file as the picker's resolve answers it now (state `ok`: not binned, in a folder the person may use, no form or comment upload); a folder by `pg_picker_folder_allowed()`, its files by the picker's list. Never `dkim.key` (`pg_file_withheld()`) nor a team chat attachment get_file.php keeps from them (`pg_chat_attachment_refused_ids()`).
- A refused one fails the request; the sentence fits its place: `studio-assistant-attachment-refused.md`.

## What does a request keep and tell?
- No column: the request's work file (`designer_ai_work.php`) keeps `attachments`; "Go on" and "Start again" carry the stopped request's.
- `pg_design_ai_work_brief()` (read by Pinegrap AI and Claude) adds one data block `attachments` (`pg_design_ai_attach_brief()`): a picture as name, kind, size and its address to place; another file as name, kind and size; a folder as its count and its first 100 files' lines.
- A folder's count past 100 uses the picker's condition (`pg_picker_where_for()`): no design files or language pictures. Never a file's contents: the gateway takes no picture parts, and what a name says is data.
- The card shows the chips over the person's words (`attachments` of `pg_design_ai_work_for_card()`).

Tests: `tests/designer_ai_attach_test.php`. Related: studio-assistant-attachment-refused.md, designer-assistant-tab.md, ui/picker-upload.md, designer-assistant-overview.md
