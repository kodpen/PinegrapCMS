---
name: widget-shows-other-page
description: A widget whose settings choose another page: who sees that content on an open page when the chosen page is private, and the line in the settings that says it
---

## Who sees a private page's content that a widget puts on an open page?
Tried on a sandbox (2026-12-26, #21562) signed out, signed in without the folder's right, with it, and as administrator:
- Comments widget, "Recent comments" list: a private page adds its comments only for a visitor who may open it; anyone else sees none ([[comments-widget-recent-gates]]).
- Form list and record view: the records of a form whose page is private are shown to whoever opens the page the widget stands on. Only the widget's own settings narrow them (the viewer filter, "Access control"), and its record filters. A public staff directory over a private staff form is made this way.
- Custom Form, "An existing form": everybody sees the form; one who may not open the form's page and sends it gets "Sorry, the page could not be found." ([[page-number-in-request]]).

## Where do the settings say it?
- One line under the setting that chooses the page, always there, private or not: `_swPrivatePageLine(kind, cfg)` in `style_designer.src.js`. The studio is not told a page's folder access there, so the line says "private" as a case.
- A form list with the viewer filter, or a record view open only to the sender or to members, has no line: the widget itself says who sees the records.
- It is a sentence, not a refusal, and changes nothing about access. A widget that gets a setting for another page's content gets its line there.

## Which widgets do not show another page's content?
- A chosen page that is only linked to (detail, next, sign-in, terms, e-mail pages) shows nothing of itself; its own folder asks when it is opened. Menu, Folder View, Photo Gallery, Search Results and Tag Cloud ask the folder for each entry ([[folder-access-readers-hunt]], [[tag-cloud-widget-hunt]]).

Tests: `tests/private_page_line_test.php`.
