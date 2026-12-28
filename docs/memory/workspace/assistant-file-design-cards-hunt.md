---
name: assistant-file-design-cards-hunt
description: Bug hunt of the file and design changes an assistant proposes on a card (ai_file_kinds.php, ai_design_kinds.php, ai_design_part_kinds.php): what was read, fixed, left
---

## What was hunted?
- The kinds file, channel_file, message_file, page_restore, page_times, bundle_publish, ad, ad_region, auto_dialog and common_region, from the proposal to Apply (PR #22705).
- Not read here: product pictures, one card for many records, chains, Artifact Canvas drawings, and what assistant-files-cards-hunt.md, designer-assistant-site-hunt.md and studio-assistant-check-hunt.md cover.

## What was fixed?
- A File Manager text file whose words could not be read (binary, too large) was written over by the card as if it had been empty: refused now.
- The card wrote it as UTF-8 whatever its encoding, and straight over the stored file: its own encoding and `pg_file_write_whole()` now (`workspace-file-text-encoding.md`, `platform/file-write-keeps-old.md`).
- An ad's or a common region's text read by the assistant was cut without a word, so its rewrite lost the end: the answer says so now.
- A text over the field's limit was cut and the card showed it as whole: refused with the limit now. A field asks for this with `'whole'` as its fifth part (`ws_change_value()`); without it a long text is still cut.
- A file's Folder and a dialog's Shared Component were bare numbers on the card: named now, the folder with who may open it.
- A restore's card did not name what was deleted since; the card of a page's times did not say that a passed time acts at once (`pinegrap-ai-design-writes.md`).
- A picture moved from a card left its languages' pictures in the old folder until the daily sweep (`core/picture-text-translation-doors.md`).

## What was read and is right?
- Who may apply a file's change: `ws_change_allowed()` asks the folder, the design flag and `ws_files_opened()`, and the target folder's edit right is asked in `ws_change_check()`.
- A file in the object store: written locally, the general job uploads it.

## What was left?
- A File in a channel card that posts a File Manager file or a new workbook shows a Name that Apply does not use (issue #22718).
- `ws_change_write_file()` does not look at the result of its UPDATE; the only way to a failure is a lost database connection.

## What does a test's stand-in hide?
- PHP's `lang()` fills `{var:1}` and leaves a plain `{var}` as it is; the Studio's `_sdT()` fills `{var}`. A Studio sentence used in PHP needs its own key.
- The page table's times are `publish_at` and `unpublish_at`; `page_publish_at` is only the save's key.
