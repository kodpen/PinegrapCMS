---
name: install-design-later
description: Design chosen later at installation: a "being set up" page (maintenance mode) until the first design, then open by itself; the set-up card's "Choose your design"
module: design_later
---

## What closes, and why?
- Owner (2026-12-01, agent question): a new site stays closed to visitors until its first design is on the site ("Evet, kapalı olsun"), for the person who leaves the design for later. A site that chose a template or the classic sample site is open from the first minute, as before (`workflow/decisions-made-product-122.md`, poll 263).
- The owed step `design_later` (`install-owed-steps.md`) writes the config_text row `install_design_later` (the time) and switches maintenance mode on with no end time (`pg_install_design_later_write()`). New installations only, the command line's with `PG_INSTALL_DESIGN=later` among them: a restored backup, an upgrade and the classic sample site never get the row.

## Who passes, what do visitors get?
- It is maintenance mode itself (`maintenance-mode-health.md`): the same gate, manager and above and the listed addresses see the site, a 503 with Retry-After on page renders only, the page cache and System Status follow it. No second mechanism, no table or column.
- Only the words change: while the row is there, the gate prints "This site is being set up and will open soon." (`pg_maintenance_message()`).
- The classic error page prints a 503 (this page and maintenance) without the red "Error:" in front (`output_error()`); before, visitors read "Error: This site is undergoing maintenance…".

## What opens it?
- "Its first design is written" means: a page of a visual design (`pg_page_visual_design_sql()`: its style is a Page Design Studio design or it carries its own tree) outside the recycle bin and the drafts folder (`pg_design_later_designed()`). Every start of the New design window writes such a page on its first save, as does a template installed from the panel or an import.
- `pg_design_later_settle()` checks it on a page render while the mode holds (before staff pass, so the administrator's own visit opens it too) and on the dashboard's facts read; with a design it switches the mode off, deletes the row, writes the Site Log line "The site opened to visitors with its first design." and drops the System Status cache.
- The row is read only while the mode holds on a page render: a normal site pays nothing.

## What does the owner's own maintenance mode do?
- Switching Maintenance Mode on in Site Settings deletes the row (`maintenance.save.php`): the mode is then the owner's, shows the maintenance words and is never ended by a design.
- "Go live" or switching the mode off opens the site without a design; the row stays, so "Choose your design" stays on the card until a design comes (verdict `waiting`).

## What does the set-up card show?
- While the site waits (fact `design_later`), "Choose your design" is the card's first step, a blocker with the line "Visitors see a "being set up" page until the first design is on the site"; "Do it" opens the New design window on its Template start (`view_system_styles.php?start=template`). It keeps the card open and is named in the go-live check after maintenance mode. Gone once the design is there.

## Tests?
- `tests/design_later_test.php`: the verdict (`pg_design_later_verdict()`), the words, the page condition, the card's first step, the doors.

Related: docs/memory/platform/install-design-step.md, docs/memory/ui/launch-journey-setup-card.md, docs/memory/designer/new-design-window.md
