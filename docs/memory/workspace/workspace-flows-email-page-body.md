---
name: workspace-flows-email-page-body
description: Flow e-mail box's "Body of the e-mail" Text / Page choice on the canvas and in the List view: the page row, its states, the picker, a contact group's page (#14217)
---

## How does the canvas show a page body?
- "Body of the e-mail" (Text / Page, `pg-seg`) for a typed or record recipient; Page hides the text box and shows the page row: tile, name (opens the page in a new tab), a pill when it is Not found, No access, In the Recycle Bin or Archived, and Choose a page / Change through `pgPicker` (kind `page`). Text sets `page_id` 0 and keeps the page to bring back. A contact group gets no choice; a page it holds shows with Remove (#14217).
- The name and state come from `picker.php` `request=resolve`; the Flows screen prints `pg_picker_script()` for it (`includes/workspace/screen.php`).

## Why?
- Before, a box with `page_id` (a converted campaign profile) showed an empty "Text of the e-mail" and only a help line "Sends page #N"; owners read it as a mail with no message (#14217).

Related: docs/memory/workspace/workspace-flows-email-campaign.md
