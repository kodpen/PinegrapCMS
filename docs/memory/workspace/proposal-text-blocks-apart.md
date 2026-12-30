---
name: proposal-text-blocks-apart
description: How a proposed rich text is told without its markup on the card, in the drawer, a sentence or a mail: paragraphs, list items and table cells stay apart (ws_change_blocks_apart())
---

## How do the paragraphs of a proposed text stay apart?
- `ws_change_blocks_apart()` (pure, `includes/workspace/changes.php`) puts a line end before every opening or closing block tag and one space between two table cells; the tags stay, the caller drops them. Inline tags (`<strong>`, `<a>`) add nothing, so a word they cut stays one word. #23725.
- Symptom it fixed: "…for months.Water the plant…" in the drawer ("See the difference") of a changed article, before approving.

## Who uses it?
- One line (card, sentences, mails, API): `ws_change_plain_text()`, where a line end reads as a space; a page's words in `ws_assist_pt_show()`.
- By paragraphs (drawer): `ws_assist_diff_lines()`. A form record's answers go through `ws_assist_diff_answers()`: "name: text" each on its own line, HTML by its paragraphs, a plain answer as stored.
- New code that shows a proposed HTML text calls one of these, never `strip_tags()` alone.

## Does it change what is compared or stored?
- No: only the shown text. A line end between two tags of the source marks nothing; a paragraph split in two is a real change and is marked.

## Why is `pg_content_proposals_compare_words()` not shared?
- It serves "Waiting Content Changes" and makes every block a space; the drawer needs lines.

## How is the drawer tried on a sandbox?
- Rows in `ws_assist_jobs`, `ws_assist_items`, `ws_ai_changes` and a `ws_messages` row are enough. `answers` of a changed form record holds every answer of the record on both sides (`from`, `to`): with only the changed ones in `to`, the drawer strikes out the rest, which no real proposal does.
