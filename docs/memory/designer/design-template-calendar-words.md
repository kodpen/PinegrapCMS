---
name: design-template-calendar-words
description: What a design template's calendar page and its links may promise (an event may take no booking), and the test that every bi- icon name of templates and block files is in the shipped font
---

## What may a template say about booking an event?
- Only what holds with and without reservations: the sample events are published without them by design ([[design-template-events-key]]), and an operator's event may be too.
- The line under the calendar's title in Zoo, Planetarium, Sports Club, Theatre and Events: "… by the month. Open an event for its details; where places are taken online, each comes as a ticket with its code." It read "Open an event to book a place", and the event page had nothing to book (#17807).
- The links to the calendar page and the meta descriptions of the calendar page and the event page name no booking either. The search words of the page ("book a place", "ticket") stay: a visitor who types them is led to the calendar.
- Test: `tests/design_template_calendar_words_test.php`. A sixth template with this calendar page is added to its file list.

## Which icons may a template or a block file use?
- Only names in `assets/fonts/bootstrap-icons/bootstrap-icons.css`: a name the font lacks draws an empty place and gives no error. `bi-anchor`, `bi-shield-heart` and `bi-badge-tv` look like Bootstrap Icons and are not in it (#17778); `bi-house-door`, `bi-person-heart` and `bi-tv` stand in their places.
- Test: `tests/design_template_icon_names_test.php` reads every PHP file under `includes/design_templates/` and every `style_designer_blocks_*.js`.

Related: docs/memory/designer/design-template-events-key.md, docs/memory/designer/design-template-filmstudio-theme.md
