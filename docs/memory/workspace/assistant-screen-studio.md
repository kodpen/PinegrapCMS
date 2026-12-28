---
name: assistant-screen-studio
description: "Watch my screen" in the Page Design Studio's Assistant tab: the canvas's outline as text, which elements are not read, the look, what differs from the panel
module: assistant_panel, designer_ai_calls
---

## What is it?
- The eye button, its menu, "Also as a picture" and the pill "Watching this screen" stand in the Context row of the Studio's Assistant tab. They are the panel column's own parts: `pg_assistant_panel_watch_button()`, `pg_assistant_panel_watch_words()` and `pg_assistant_watch_switch.js`; one switch for all screens (`assistant-screen-view-switch.md`).
- The Studio's side: `assets/js/designer_ai_watch.js` (`PgAiWatch`), in the Studio's assistant bundle (`includes/designer_parts/ai.php`). The bundle also carries the shared `pg_assistant_watch.js` and `pg_assistant_watch_switch.js`; a second load of either returns at once (`tests/js_bundles_test.php` names what two bundles share).

## What does the assistant get?
- Text: the page, the design, the canvas size, the selected element, and the canvas's outline, one element a line, a space deeper than the one it stands in: `[id] name <tag.class>: words`. Never the Studio's panels.
- An element selected inside a shared component or a system widget: `Selected: Link <a.navbar-brand>, in the shared component "Header"`, then whether a request can change it (`aiBridge().selectedInside()`, #22221). A component's id can equal a page element's, so `selected()` asks `_resolveSharedSid()` first. One filled from a record (`_bindings`) tells no words.
- With the picture on, a frame of the tab with the first turn, and one with each look.
- `ai_ask` takes `screen_view` and `screen_picture`; a line sent while a request runs carries its text too.
- The text is told as data between marks, with a sentence of its own for the Studio (`ws_talk_screen_view_told($text, true)`).
- The page's tree goes with every Studio question, switch on or off, as it always did. The switch adds what the person looks at now.

## Which words of an element are not read?
- An element whose type, name or id is a password's, a key's or a card's, by the rule of the panel's column (`told.secret`), and what is marked `data-pg-secret`, with everything in it: the line says "(not read)" and the picture covers it.
- The Studio keeps a field's `type`, `name` and marks in `props._attrs`, a list of name and value; a rule that reads `props.name` misses them.

## How is a look answered?
- `look_at_screen` has a description of its own in the Studio (`ai_screen.php`). The tab asks `ai_screen` every 3 seconds, only while the switch is on, the tab is in sight and a request waits.

## What is not there?
- `fill_screen`: a change of the page is a proposal of the page tools.
- The question "may I see your screen?" (`assistant-screen-question.md`).
- Claude is given the text, not the picture (`assistant-screen-picture.md`): the menu says so (`sees_screen` of the tab's assistants).
- A press in the Studio does not touch whether the panel's column is open: `pg_assistant_panel_state_keep()` changes `open` only when it was sent.

Tests: `tests/assistant_screen_studio_test.php`.

Related: docs/memory/workspace/assistant-screen-workspace.md, docs/memory/workspace/assistant-screen-view.md, docs/memory/workspace/assistant-studio-records.md
