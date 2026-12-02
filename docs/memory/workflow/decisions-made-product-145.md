---
name: decisions-made-product-145
description: Decisions made, product part 145 (2026-12-02): below 768 px every panel screen shows its name in one line above its content; the top bar stays as it is
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. An earlier part: `decisions-made-product-144.md`.

## Does a panel screen say its name on a phone? (owner, 2026-12-02, agent channel poll 25, message 360)
- Before: below 768 px the top bar does not draw the page heading (it showed cut off, #4529). A list such as Orders, Products or Shipping methods opened straight on its rows, and only the menu said which screen it was.
- How it came up: the architect's pass over the toured screens at 375 px on 2026-12-02.
- The question, with the ways offered: yes, one line at the head of the page; no, as it is.
- Owner: "Evet, sayfanın başında bir satır".
- Decided: below 768 px every panel screen shows its name in one line above its content. The top bar stays as it is. The cost accepted: about 32 px of height on every screen.
- Architect (2026-12-02): the line is the name alone (no description, no count); a screen whose breadcrumb trail already ends in the same words gets no second line.
- Not changed: the top bar's phone rules (`ui/panel-top-bar-phone.md`): the bar still draws no heading below 768 px. A status line a screen prints in its page because the heading is hidden stays.
- Running sites: nothing stored changes.
- Plan: `plans/phone-width-fixes.md`, step PW5 (`plans/phone-width-fixes-pw4.md`).

Related: docs/memory/workflow/decisions-made-product-144.md, docs/memory/plans/phone-width-fixes-pw4.md, docs/memory/ui/panel-top-bar-phone.md
