---
name: forward-quick-edit-hunt
description: Bug hunt (2026-12-22) of messages chosen together (forward.php) and the record drawer's quick edit (quick_edit.php): eight faults fixed, what read clean, what was left
---

## What was fixed?
- Record drawer: a typed `12,50` saved as 1250.00, a box that cannot be read taken as empty (`workspace-quick-edit-drawer.md`); no save beside a direct message or a talk with an assistant; a current account's values in the channel's decision (`workspace-quick-edit.md`).
- Forwards: a forward sent on arrived empty; an MCP agent's answer named the asker's; no name for a direct message, and no caution in the Forward window outside a private channel (`forwardCaution()`: a private channel's discussion too); a deleted forward kept its copies (`workspace-api-forward.md`).
- Guest page: a forward without words left an empty line in a shared channel; `ws_guest_messages()` leaves it out. The copies are never shown to a guest; the words above them are.
- Tests: `tests/workspace_forward_hunt_test.php`, `tests/workspace_quick_edit_hunt_test.php`.

## What read clean?
- Forwards: the source needs `ws_can_read_channel()`, one channel a time, nothing deleted; no forward into a guest's room, a talk with an assistant, an archived or an unwritable channel; tags in a copy are drawn by the reader's rights and ring nobody; the original's link only for who reads it; the file goes as its name; order kept; a second press is held while one is sent.
- Notes: a closed notes lock and the length limit are asked before a note is written.
- Quick edit: rights by kind, a record in the Recycle Bin or gone, the stale check (seen on a sandbox with two screens), all fields checked before the first write, the applied row in `ws_ai_changes`, the zero date.

## What was left?
- An applied proposal's decision still lists a current account's values: `ws_change_decision_private()` in changes.php names only a contact.
- Forward as e-mail (mail_forward.php) reads the chosen messages itself: a forward goes empty and an MCP agent's answer in the asker's name; a `bug` issue.
- A direct message's own menu offers no Choose messages; its forwards come over the Site API.

Related: docs/memory/workspace/workspace-api-forward.md, docs/memory/workspace/workspace-quick-edit.md
