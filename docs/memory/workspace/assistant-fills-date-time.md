---
name: assistant-fills-date-time
description: An assistant fills a record's date, time and date-and-time fields in the site's time zone, and what the Site keeper publishes gets its publication date where the page holds a record back to it
---

## Which fields of a form's record does an assistant fill?
- Text box, text area, e-mail address, and date, time, date and time: on a new submission, a change of a stored one (kind `form`) and a new record of a collection (`record_new`), one or several in an answer. One reader for all of them: `includes/workspace/answer_dates.php`, called by `ws_changes_input()`.
- A new record of a collection takes a choice too; a file goes by `files`. Check boxes and signatures are filled on the record's screen.

## How is a date or a time written?
- `YYYY-MM-DD`, `HH:MM` (24 hours), `YYYY-MM-DD HH:MM`, in the site's time zone; a moment with an offset or `Z` is turned into the site's zone. Anything else, or a day or an hour that does not exist, is refused by the field's name with the form it takes.
- Not read: `05.06.2026`. A model does not know whether the site writes the day or the month first, and a wrong day is not seen. What a person types on a card is read the site's way.
- What each field takes stands in `text_fields` of the record a model reads.

## Why was a published article seen by nobody?
- Its page shows a record from its `publish_date` on (News, Magazine, Podcast Network), and an assistant could not fill that field: the record was complete with an empty date.
- A record the Site keeper publishes gets the moment of the publication in that field, when it is empty. A date somebody set stays, a coming one too. The date is part of the change, so the card says it and Undo takes it out.
- Which field: one the record page's own filter compares "at most" with now (`api_form_frame()`, `live_filters`). A list alone never names one: a list of past events would put today into an event's day.

## What happens to a card that waited over the update?
- It holds the text answers alone. The check compares the answers the card names, so a date field that is read now does not make it stale.

Tests: `tests/workspace_answer_dates_test.php`. Related: [[workspace-flows-assist-record-new]], [[assistant-post-change]], [[assistant-post-dates]], docs/memory/designer/design-template-going-out-date.md
