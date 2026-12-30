---
name: assistant-fills-date-time
description: An assistant fills a record's dates, times and one-answer choices; what the Site keeper publishes gets the live Status and the publication date its page asks for
---

## Which fields of a form's record does an assistant fill?
- Text box, text area, e-mail address, date, time, date and time, a choice of one answer (pick list, radio button) and a choice of several (`assistant-fills-several-answers.md`): on a new submission, a change of a stored one (kind `form`) and a new record of a collection (`record_new`), one or several in an answer. One list for the first two, `ws_answer_fills()` in `includes/workspace/answer_fields.php`; `ws_changes_input()` reads the dates.
- A choice takes one of its field's options and nothing else; the refusal and `text_fields` name them. A field that points at other records is asked by its kind.
- A file goes by `files`. A single check box is a statement of the person (`assistant-leaves-statement-box.md`); that and a signature are filled on the record's screen.

## How is a date or a time written?
- `YYYY-MM-DD`, `HH:MM` (24 hours), `YYYY-MM-DD HH:MM`, in the site's time zone; a moment with an offset or `Z` is turned into the site's zone. Anything else, or a day or an hour that does not exist, is refused by the field's name with the form it takes.
- Not read: `05.06.2026`. A model does not know whether the site writes the day or the month first, and a wrong day is not seen. What a person types on a card is read the site's way.
- What each field takes stands in `text_fields` of the record a model reads.

## Why was a published article seen by nobody?
- Its page shows a record only with the live Status and from its `publish_date` on (News, Magazine; Podcast Network by a day). An assistant could fill neither on a stored record, so it was complete and unseen: its Status still a draft's, its date empty.
- A record the Site keeper publishes (`ws_publish_change()`, asked in `ws_change_apply()` right before the write) gets the Status its page asks for, and the moment of the publication in an empty date. A date somebody set stays, a coming one too.
- What it fills is part of the change (`answers`), but a taking back writes `complete` alone: the Status and the date stay on the draft (`site-keeper-publish-told.md`). The run's record names each with its value (line `shown_set`). `filled` on the change's `answers` holds the names of what it filled, apart from what the change wrote itself.
- Which fields: those the record page's own filter names (`api_form_frame()`, `live_filters`): "is equal to" on a choice, "at most" now on a date. A list alone never names one: a list of past events would put today into an event's day.

## What happens to a card that waited over the update?
- It holds the text answers alone. The check compares the answers the card names (`ws_answers_now()`), so a date or a choice that is read now does not make it stale.

Tests: `tests/workspace_answer_fields_test.php`. Related: [[workspace-flows-assist-record-new]], [[assistant-post-change]], [[assistant-post-dates]], docs/memory/designer/design-template-going-out-date.md
