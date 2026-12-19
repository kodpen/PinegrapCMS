---
name: workspace-file-text-encoding
description: The text window of a conversation saves a file in the encoding it was read in (UTF-16 with its BOM, UTF-8 with or without one, Windows-1254), or refuses the save
---

## Which encoding does a save of the text window write?
- The one the file was read in: `ws_file_text_save` (actions.php) reads the message's file again with `ws_file_text_source_encoding()` and writes the edited words with `ws_file_text_encode()`, both in `includes/workspace/file_edits.php`.
- `ws_file_text_encoding()` (pure) reads it as `ws_file_text_decode()` does: a UTF-16 LE or BE byte order mark, a UTF-8 one, valid UTF-8 without one, else Windows-1254.
- UTF-16 is written with its BOM; UTF-8 keeps its BOM, and a file with none gets none; Windows-1254 stays Windows-1254. Both the replace and the edited copy sent in reply are written so.
- Line ends are not kept: the window sends `\n`, as before.

## What if the edited words cannot be written in it?
- The save is refused with "Some of the characters you wrote cannot be saved in this file's encoding. Remove them and save again."; the encoding is never changed silently. In practice only a Windows-1254 file meets it (an emoji, a letter outside Turkish and Western European), or broken UTF-8 sent by a caller.
- The test is a round trip: converted and read back, the words must be the same (a missing character comes out as "?").
- The written bytes, not the words, are held to `WS_FILE_TEXT_MAX`: UTF-16 takes two bytes a letter, and a larger file would no longer open in the window.

## Why?
- Architect (2026-12-19, agent channel note 39): a file must open in the program it came from as it did before. Before this, a UTF-16 file (Notepad's "Unicode", Excel's "Unicode text") was written back as UTF-8 without a BOM: Pinegrap kept its letters, but Excel reopening the .txt read the Turkish letters wrongly.
- Tests: `tests/workspace_file_edits_test.php` (`text_encoding`, `text_encode`, `save_wiring`).
