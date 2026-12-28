---
name: form-card-file-and-signature
description: The card of a tagged form submission and {{form_fields}}: when "(file attached)" and "(signed)" are written for a file upload or signature field, when the field is left out, and how a date or a time is written
---

## When does a submission's card say "(file attached)" or "(signed)"?
- `ws_events_form_values()` (`includes/workspace/watch.php`), the only place that writes these words: the card under a message that tags a submission, and `{{form_fields}}` of a scheduled action.
- Both only where a file stands behind the answer: `form_data.file_id` names a row that is still in `files`. A signature is a file too (its drawing), so its field type is asked before the file: "(signed)", never "(file attached)".
- An upload field or a signature left empty still has its `form_data` row, with `file_id` 0 (`submitted_form_writes.php`). It is left out like any other empty field and takes none of the card's places.
- An answer whose file was deleted in the File Manager keeps the old number in `file_id`; it is left out as well.
- Symptoms fixed (#21851): "Cover picture: (file attached)" for an empty upload field; a signed signature read "(file attached)" and an unsigned one "(signed)".

## How is a date or a time written there?
- `ws_events_form_moment()`, in the site's date and time format (`pg_short_time_text()`): "28.12.2026" as beside it on the card. A zero date is an empty answer; words typed before the field became a date stay as they are. Until #23097 the stored "2026-12-28" was printed.

Tests: `tests/workspace_form_card_values_test.php`.

Related: docs/memory/core/form-rich-answer-in-plain-text.md, docs/memory/workspace/workspace-tag-card.md
