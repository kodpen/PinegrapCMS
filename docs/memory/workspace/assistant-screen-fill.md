---
name: assistant-screen-fill
description: The assistant fills the open panel form: fill_screen, which fields the server lets through, how the column writes each kind of field, the card with Undo, when nothing is written
module: assistant_panel
---

## What is it?
- While "Watch my screen" is on, Pinegrap AI writes values into the fields of the screen the person has open. It writes values and nothing else: no save, no press, no move. The person saves.
- The tool is `fill_screen` (a list of key and value), offered as `look_at_screen` is (`assistant-screen-look.md`).

## How does a field get its key?
- `assets/js/pg_assistant_fill.js` lists the screen's fields beside the watch's text: key (the field's name), label, type and, for a select or chips, the choices (at most 50). A field the watch does not read is not listed.

## Which fields may be filled?
- The server lets through only the keys of the last look at that very screen (`includes/workspace/ai_screen_fill.php`). Never a file field, a password, a field marked secret, a screen marked `data-pg-secret="screen"`, nor a security screen (users, roles, permissions, Application Access, keys, sign-in, firewall, payment accounts). The browser checks the same again.

## When is nothing written?
- Another screen is open than the one looked at, or the same screen was loaded again: the card says so.

Related: assistant-screen-view.md, assistant-screen-look.md, ui/assistant-panel-cards.md, ui/pg-field-wrappers.md
