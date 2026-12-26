---
name: erasure-own-notes-profile
description: What a personal data erasure does with the account's Workspace profile and own notes: which notes go, which stay, their files, groups and lock, the dry run and the export
module: privacy_own_notes
---

## What happens to an erased account's Workspace profile and notes?
- Architect (2026-12-25): the profile (`ws_profiles`: mail signature, meeting address) and the person's own notes go with the account, as their own plans do.
- A note is their own when no channel owns it (`owner_channel_id = 0`) and nobody else reads it. A share with a channel or a person that no longer exists does not count, and two accounts of the same person are one reader.
- A shared note stays; its writer is shown as "Former member" once the account is gone, as no name is stored in the note. "Hand over the work" gives no notes; a note moved by "Move to this channel" stays, as it is the channel's and its members work in it.
- Notes have no bin: the delete is final. "Erase personal data" names the number under "Own Workspace notes" before it is confirmed.

- An account's deletion takes the same notes (`account-own-workspace-rows.md`).

## What goes with a note?
- Its versions, places, blocks and inbox lines (`ws_note_delete_rows()`), the text of what was asked of an assistant in it (`ws_ai_requests`), and the files in its folder that nothing uses by id or by name. A file in use stays, open to an administrator alone (`platform/deleted-place-keeps-file-rule.md`); its folder, which had the note's title as its name, is then called "Files of a deleted note" with the folder's number.
- They go before the note's own row, so an erasure finished later finds them again (core/privacy-erasure-can-be-finished.md).
- The account's note lock, import marks, shares given to it and groups nobody else sees go too; a group it shared stays.

## What does the export list?
- In the `workspace` section, one `note` row for each of the same notes: number, dates and file count, never the title or the text: whoever runs the export would read a private note. One line on the screen, in the JSON file (`own_notes`) and in the PDF summary says so (`pg_privacy_own_notes_line()`).

## Where is it, and what keeps it whole?
- `pg_privacy_own_notes_where()` is the one condition of the dry run, the erasure and the export (`includes/fn/privacy_own_notes.php`), the `ws_notes` entry of `pg_privacy_erase_tables()`.
- `tests/privacy_own_notes_test.php` reads the schema: a new `ws_note*`, `ws_profile*` or `ws_personal*` table with a `user_id` fails until the erasure reaches it.

Related: core/personal-data-erasure.md, workspace/personal-calendar-census-privacy.md, core/personal-data-export.md
