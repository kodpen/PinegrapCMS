---
name: bug-hunt-areas-screen-installer
description: Bug hunt screen-installer (2026-11-29, #12421): the installer's Administrator step and a new installation's last screen on a second database; the fault fixed, what read clean
---

## What did the hunt cover?
- The installer's Administrator step ("Site name" first) and a new installation's last screen ("Set up your site", "View site", the mail note), held against `ui/first-day-drawing.md` board B.
- Installed through the browser wizard on a second database of the sandbox (`pinegrap_second`, `data/config.php` pointed at it for the run), English panel, Turkish starter with the default design template, at 1440 and 390 px, light and dark.

## What was found and fixed?
- "Set up your site" did nothing it promised: the wizard copies the streamed result into `#pg_run_result` inside `install_form`, the parser dropped the button's nested `<form>`, and the click resubmitted the installer page; nobody was signed in. The buttons also lost their row and sat beside the head. Fixed in #12421 (`ui/first-day-sign-in.md`); the click now opens `welcome.php` signed in, with "What is this site for?".

## What read clean?
- The Administrator step empty, refused with every field (the alert lists "Site name is required." first), and with a 100-character name with `&`, `<` and quotes (cut at 100 by `maxlength`, shown escaped in the install log).
- The last screen's head, figures, buttons and notes at both widths and themes; no PHP error in the page and no console error but the design step's sandboxed previews.
- A field fixed after a refusal stays red until "Next" is pressed again: the same on every step, not a fault of this area.
