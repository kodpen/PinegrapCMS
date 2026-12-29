---
name: workspace-file-edits-hunt
description: Bug hunt of editing a file posted in a Workspace conversation (file_edits.php): two saves at once, a stale text save, UTF-16 text files, Markdown headings beside code blocks
---

## What was read?
- `includes/workspace/file_edits.php` whole; its callers `ws_file_text` / `ws_file_text_save` / `ws_file_history` (actions.php), `workspace_file_save.php` (image editor), `ws_api_message_file_replace()` (api_message_files.php), the office save (actions.php, api_office_files.php); `openText()` in workspace.js.

## What was fixed?
- Two saves over one file at once (two tabs, two editors): both wrote a history row from the same old file and the last UPDATE won, so the first save's file was in neither the message nor its version list.
- `ws_message_file_replace()` now moves the message only `WHERE file_id` is still the one it read, checks `mysqli_affected_rows()`, and on a lost race takes its stored file back (`ws_upload_discard()`) and answers "This file was changed meanwhile. Open it again to see its newest version." The history row is written after the move, so a failed move leaves none.
- The text window saved over a newer version unseen: `ws_file_text` now returns `file_id` (the version opened), `openText()` sends it back, and `ws_file_text_save` with `as: replace` refuses when `ws_file_edit_stale()` finds the message carries another file. A caller naming no `file_id` (0) is not checked. An edited copy sent in reply is not checked.
- A UTF-16 text file (Notepad's "Unicode", Excel's "Unicode text") opened as "too large, or is not text": its NUL bytes were read before decoding. `ws_file_text_decode()` (pure) reads a UTF-16 LE/BE byte order mark, then UTF-8, then the site language's code page; NULs after decoding still mean no text. A save writes the file back in that encoding (`workspace-file-text-encoding.md`).
- Markdown headings (`ws_markdown_headings()`, the "As it reads" tab): a line that only started with backticks (```` ```x``` text ````) or a ```` ```js ```` line inside a block flipped the code state, so every heading after it stayed "# …" or one in code turned bold. It now reads blocks with `ws_code_fence_lines()`, as the conversation draws them (`workspace-code-fences.md`). "# C#" kept "C" only: a closing run of # needs a space before it.
- The versions line ("Edited · 1 earlier version") stood half the feed away from a picture on a wide screen: `.ws-file-versions` was inline beside its box. It is a line of its own under the file (#23087).

## What read clean?
- Who may replace: `ws_file_can_replace()` needs the poster, an unlocked message and `ws_can_post_channel()` (archived channel, left member, read-only direct, mailbox room all refused). A deleted message is refused by `ws_file_edit_target()`.
- `ws_file_edits_visible()` / `ws_file_versions_counts()` agree (own tests); `ws_file_edit_name()` with no extension or two dots; the JS strings list.

## What is left open?
- `workspace_file_save.php` with `part=drawing&as=replace` (not sent by the panel) would point the message's own file at the drawing part; the conditional UPDATE now refuses it, since the message's file is not the part's.
- The image editor has no opened-version check like the text window's: a second tab renders its edit onto the newer picture rather than refusing.
