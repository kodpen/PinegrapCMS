---
name: new-site-design-choice-steps
description: Plan part (architect 2026-12-01): steps ND3 to ND8 of the new site's design choice: the installer's five steps, the design step, design later, the feature pages, the leftovers
---

## Which steps? (M about 1,000 product lines, S under 400; each waits for the one before it)
- ND3 (M) the installer in five steps: Language, Database, Administrator, Design, Summary.
  - Step 1 "Language" asks one thing, the language: it is the panel's language and chooses the starter content (plan, the architect's line). Its second way, "Restore a backup", lists the server's backups and the zip as today's Source step does; whoever takes it never sees the Design step.
  - The Source step and its two "starter site" cards leave; no folder name is shown. The summary names language, database, administrator and design.
  - The side card "What is new in this version" is not drawn on a new installation; the upgrade screen keeps it.
  - The command line installation and an installation continued after a cut keep working (`release/upgrade-runner-behavior.md`).
- ND4 (M) the Design step. On top "What is this site for?" with the purposes of the first day (`ui/launch-journey.md`) as chips that filter the templates, and a search box; the answer is kept so the first day does not ask again. Under the templates a small link "Install with the classic sample site (advanced)" in place of the "Standard installation" card, and a choice "I will choose the design later in the panel". The preview, look and palette of a chosen template stay as they are.
- ND5 (M) design later. A site installed without a design answers visitors with a "being set up" page and its administrator with the site, until its first design is written, then opens by itself; the set-up card's first step "Choose your design" opens the New design window. New installations only. It uses what the maintenance mode stores (`platform/`); if it needs a value of its own, the step stops and asks the architect.
- ND6 (M) the feature pages whatever the start. When a start of the New design window leaves a page type without a page (sign-in, registration, my account, the password pages, search results; cart, express order and checkout while the shop is on), the pages of those types are written from hello-pinegrap's in the new design. `my_account.php` no longer answers 404 on a site without the page.
- ND7 (S) what a template at installation leaves of the starter site: the menu items whose page is gone, the common regions no page uses and the starter's empty folders go with the removal. Sample products, contacts and calendars stay.
- ND8 (S) close-out: the installer's steps into `platform/install-design-step.md` and its neighbours, the owner's words into the decisions list's part, both plan files deleted.

## What does every step keep?
- The plan's "What must it never do?": no running site, restored backup or template file is touched.
- Screens in the look (`design_examples.php`, `ui/screen-composition-rules.md`), opened on a sandbox at 1440 and 390 px, light and dark; texts through `lang()` with their Turkish.
- No table and no column; a step that needs one stops and asks the architect.
