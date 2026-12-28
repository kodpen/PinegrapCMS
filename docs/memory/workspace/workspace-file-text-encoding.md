---
name: workspace-file-text-encoding
description: The text window of a conversation saves a file in the encoding it was read in (UTF-16 with its BOM, UTF-8 with or without one, its country's code page), or refuses the save
---

## Which encoding does a save of the text window write?
- The one the file was read in: `ws_file_text_save` (actions.php) reads the message's file again with `ws_file_text_source_encoding()` and writes the edited words with `ws_file_text_encode()`, both in `includes/workspace/file_edits.php`.
- `ws_file_text_encoding()` (pure) reads it as `ws_file_text_decode()` does: a UTF-16 LE or BE byte order mark, a UTF-8 one, valid UTF-8 without one, else the code page of its country (`core/text-file-code-pages.md`). A character set picked in the .csv preview does not reach this window.
- UTF-16 is written with its BOM; UTF-8 keeps its BOM, and a file with none gets none; a file in a country's code page stays in it (`pg_text_file_bytes()`). Both the replace and the edited copy sent in reply are written so.
- Line ends are not kept: the window sends `\n`, as before.

## What if the edited words cannot be written in it?
- The save is refused (code `encoding`) and the window asks "Some of the characters you wrote cannot be saved in this file's encoding (Windows-1250). Save the file as UTF-8?"; the encoding is never changed silently.
- "Save as UTF-8" sends the same words with `encoding=utf-8` (any other value is ignored); Cancel leaves them in the window. The name stays; a .csv or .tsv gets a byte order mark for Excel; an XML declaration or meta charset in the text is changed too, or the save refused (`ws_file_text_as_utf8()`).
- One who may not save there is not asked, and Pinegrap AI's file change is refused with "Remove them and save again.".
- In practice only a file in a country's code page meets it (an emoji, a letter the page lacks, or a byte of the file that had no letter and reads as U+FFFD), or broken UTF-8 sent by a caller.
- The test is a round trip: converted and read back, the words must be the same (a missing character comes out as "?").
- The written bytes, not the words, are held to `WS_FILE_TEXT_MAX`: UTF-16 takes two bytes a letter, and a larger file would no longer open in the window.

## And a File Manager file changed from an assistant's card?
- The same rule (kind `file`, `ws_ai_wf_file_bytes()`, #22705): its own encoding, or a refusal. The file's last line end is kept, a blank text empties it, and a file whose words cannot be read (binary, or over `WS_FILE_TEXT_MAX`) is refused, never written over.
- Before: the card wrote UTF-8 whatever the file was, and an unread file was replaced as if it had been empty.

## Why?
- Architect (2026-12-19, agent channel note 39): a file must open in the program it came from as it did before. Before this, a UTF-16 file (Notepad's "Unicode", Excel's "Unicode text") was written back as UTF-8 without a BOM: Pinegrap kept its letters, but Excel reopening the .txt read the Turkish letters wrongly.
- Tests: `tests/workspace_file_edits_test.php` (`text_encoding`, `text_encode`, `save_wiring`).
