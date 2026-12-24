---
name: log-line-language
description: The language of a text staff read later but a visitor's request writes (Site Log, order note, trail, Workspace post): pg_log_lang() or pg_staff_lang(), and the test that keeps it
module: lang, forms
---

## Which helper does a stored staff text take?
- A text is stored as it was worded, so it is worded for its reader at that moment: `pg_log_lang()` for one line, `pg_staff_lang()` round several. Plain `lang()` speaks the language of the page the visitor is on.
