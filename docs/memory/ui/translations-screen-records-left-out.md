---
name: translations-screen-records-left-out
description: Translations screen: the note naming the collections whose contents no list or page includes in the translation, where it stands, and the one finder it shares with the Site keeper
---

## Why does a search for an article's words find nothing on "Translations"?
- "Include the contents in translation" (`translate_records`) is off on the form's list and record widgets: the records' texts are then never read into the store. A note names those collections.
- A new widget of a form used as a collection comes with it on, unless it shows each person only their own records; a widget made before that, or one of another form, has it off until a person turns it on (`designer/widget-translated-by-default.md`).

## Which forms does it name?
- `pg_tr_record_forms_left_out()` (`includes/translate/content.php`): drawn by a list or record widget on a public page (`get_access_control_type()` is `public`), included by none. One widget that includes the records takes the form out of the note. A form in the recycle bin, with no complete record or drawn on no public page is not named.
- The name is the form's, else its page's. The widget types are in one place: `pg_tr_record_widget_types()`.
- Architect (2026-12-30): a form drawn only behind a sign-in is never named. It may be an inbox (the Magazine design's contact form), and a designer who followed the note would send visitors' messages to the translation, with machine translation to an engine outside. No other mark tells an inbox from members' articles; every one would be a guess. The price: on articles for members only the note is silent, the switch can still be turned on.

## Where does a name lead?
- To the page that draws the records, in the designer: `pg_tr_record_form_page()` (a visitor's page before others, a record's page before a list's) and `pg_tr_record_page_url()`. The Site keeper's `ws_keeper_translated_url()` uses the same two, and for its one known form falls back to a page behind a sign-in: a second finder is never written.
- Only for who may change the design (`pg_designer_is_full()`); a manager reads the names as plain text.

## Where does the note stand?
- `pg_tr_screen_left_out_place()`: above the texts of the whole site and of the group "Forms"; under "No text matches the filter." when a search found nothing, there and on a page's texts. An empty search has it under that line alone, as a paragraph stands once on a screen (`screen-composition-rules.md`). Not in the other groups, not above a page's own texts.
- `pg_tr_screen_left_out_html()`: three names (`PG_TR_LEFT_OUT_NAMES`), then "and {n} more"; one name takes "Its contents are not …", several "Their contents are not …".

## What does it cost?
- Sandbox, about 230 pages, 4 forms named: the first draw went from 111 to 121 ms (median of 12, 2026-12-30). The scan of the pages' trees (`pg_sw_widget_page_index()`) runs once a request, and only when a form is left out.

Tests: `tests/translations_screen_test.php`, `tests/site_keeper_languages_test.php`.

Related: docs/memory/ui/translations-screen-overview.md, docs/memory/workspace/site-keeper-languages.md
