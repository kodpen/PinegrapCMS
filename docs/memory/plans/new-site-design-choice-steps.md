---
name: new-site-design-choice-steps
description: Plan part (architect 2026-12-01): steps ND3 to ND11: the installer's five steps, its screen drawn anew in the panel's look, the design step, design later, feature pages, leftovers
---

## Which steps? (M about 1,000 product lines, S under 400; each waits for the one before it)
- ND3 (M) the flow in five steps: Language, Database, Administrator, Design, Summary. Step 1 asks one thing, the language (the panel's and the starter content's, plan); its second way "Restore a backup" lists the server's backups and the zip, and never sees the Design step. The Source step and its two "starter site" cards leave. The command line installation and a continued installation keep working. It moves today's markup and adds no styling: ND4 to ND7 draw the screen.
- ND4 (M) the new screen's frame and the steps Language, Database, Administrator, Summary: `plans/new-site-design-choice-screen.md`.
- ND5 (M) the Design step in that frame. On top "What is this site for?" with the first day's purposes (`ui/launch-journey.md`) as chips that filter the templates, and a search box; the answer is kept so the first day does not ask again. Under the templates a small link "Install with the classic sample site (advanced)" in place of the "Standard installation" row, and a choice "I will choose the design later in the panel". The chosen template's preview, look and palette stay.
- ND6 (M) the installation's progress and result, and the restore way, in the frame (screen file).
- ND7 (M) the other states in the frame: the lock screen, the existing site's warning, the upgrade, its failure and the roll-back, the demo notice. The old screen's style block, markup and script go; nothing of the old drawing is left in `install/index.php`.
- ND8 (M) design later. A site installed without a design answers visitors with a "being set up" page and its administrator with the site, until its first design is written, then opens by itself; the set-up card's first step "Choose your design" opens the New design window. New installations only. It uses what the maintenance mode stores (`platform/`).
- ND9 (M) the feature pages whatever the start. When a start of the New design window leaves a page type without a page (sign-in, registration, my account, the password pages, search results; cart, express order and checkout while the shop is on), those pages are written from hello-pinegrap's in the new design. `my_account.php` no longer answers 404 on a site without the page.
- ND10 (S) what a template at installation leaves of the starter site: the menu items whose page is gone, the common regions no page uses and the starter's empty folders go with the removal. Sample products, contacts and calendars stay.
- ND11 (S) close-out: the installer's screen and steps into `platform/install-design-step.md` and its neighbours, the owner's words into the decisions list's part, the plan's three files deleted.

## What does every step keep?
- The plan's "What must it never do?": no running site, restored backup or template file is touched.
- The installer works after every step: a step that draws a part anew leaves the parts not yet drawn working inside the frame.
- Screens opened on a sandbox at 1440 and 390 px, light and dark; texts through `lang()` with their Turkish.
- No table and no column; a step that needs one stops and asks the architect.
