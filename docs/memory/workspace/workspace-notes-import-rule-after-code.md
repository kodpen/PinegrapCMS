---
name: workspace-notes-import-rule-after-code
description: Notes import: a --- or === line right under a closing code fence is a rule or plain text, never a setext heading's underline (PR #15784)
---

## What does a --- under a code block become on import?
- A rule. `ws_note_import_convert()` (includes/workspace/notes_io.php) keeps the place of the fence that closed the last code block; a `---` right under it stays `---` and a `===` stays as written. Only a line of words is underlined into `##` / `#`.

## What was the symptom?
- A Markdown file with a code block followed straight by `---` (Obsidian section breaks) came in with the closing fence turned into `## ```` ``` ````: the code block never closed and the rest of the note was drawn as code (PR #15784). Test: `test_workspace_notes_io_import_rule_after_a_code_block` in tests/workspace_notes_io_test.php.
