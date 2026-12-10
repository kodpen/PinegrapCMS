---
name: no-side-stripe
description: No coloured bar on a card's or a row's left edge: the three looks that replace it (Chosen item, Card of a kind, State badge on the Design examples screen) and check_look's bar count (SS1 #14744)
---

## What replaces the coloured bar on a left edge?
- Owner (2026-12-10, `workflow/decisions-made-product-197.md`): no card or row in the panel, the Workspace or the designer's own screens carries one. Each meaning has a look on the Design examples screen (`design_examples.php`, `pg_look_examples_no_bar_sections()`), recipes in the "Look A: without a side bar." block of `backend.src.css`.
- Chosen item ("Chosen item"): `.pg-chosen`, a light accent fill (`--pg-tint-select`, stronger than hover in both themes) and a 1 px inset frame in the accent; `.pg-chosen-fill`, the fill alone and the heavier name, for a side list's link. Inset, so nothing moves. The item carries `aria-current="true"` (`"page"` for a link to a screen).
- Card of a kind ("Card of a kind"): `.pg-kind-card` (1 px border colour frame, `--pg-kind-radius` or the card radius), head `.pg-kind-head` with a `.pg-icon-tile` and `.pg-kind-name` holding `.pg-kind-label` (the kind's word in the tone's text colour) over the title; `.pg-kind-body` under it. The tone class (`.pg-tone-*`) sits on the card. A bar across a list's top (pinned, open) is `.pg-kind-strip`: full width, quiet fill, icon first, `.pg-kind-strip-text`.
- State ("State badge"): `.pg-pill` with the state's tone and word beside the title ("Urgent" rose, "High" amber); with no room `.pg-state-dot` (8 px, `role="img"`, the word as `aria-label` and `title`); unread `.pg-unread-title` with `.pg-unread-dot` first; a status line `.pg-status-line`, quiet text, icon first.
- What stays: a quotation's 2 px line in the border colour, a drag's drop line, a gap in the surface colour between segments, and the list tables' shown-row accent edge until the owner answers (`list-table-modern-look.md`).
- The designer's own screens (SS5 #14765) take the same looks in their own tokens: `designer/designer-screens-without-side-bar.md`.

## How are bars counted?
- `pg_look_bar_count()` in `tools/look_rules.php`: a rule drawing the left or inline-start edge 2 px or wider in a colour (`border-left`, `border-inline-start`, their `-width` with a colour in the same rule), a rule recolouring that edge with a token, or `box-shadow: inset <n>px 0 0` with n ≥ 2. The look's own blocks are counted too.
- Not a bar: a line token colour (`--pg-border-color*`, `--pg-rule`, any `*-line`, the designer's `--sd-panel-border`, `--sd-input-border`, `--sd-border*` since SS5 #14765), a surface token (`--pg-bg-*`, `--pg-surface*`, `--pgie-surface`), transparent, a `var()` width, under 2 px, a selector naming a drag or a drop. Tests on small sheets: `tests/check_look_test.php`.
- Sheets (`pg_look_bar_stylesheets()`): the panel stylesheets of `look-check.md`, plus `workspace_guest.css`, `workspace_approval.css` and the designer's `style_designer.css`, `style_designer_theme_drawer.css`, `style_designer_console.css` (bar only there).
- `tools/check_look.php` keeps `bar` per sheet in `check_look_baseline.json`: a new bar fails, a removed one is a notice and `--update` lowers it. `php tools/check_look.php --bars assets/css/<file>.css` lists a sheet's bars by selector.

## Which places took the looks?
- `ui/no-side-stripe-places.md`: the Workspace's cards of a kind (SS2 #14761), the chosen items (SS3 #14787) and the states (SS4).

## What is the count now?
- SS1 (2026-12-10): 58. After SS2 (#14761), SS5 (#14765), SS3 (#14787) and SS4: `backend.src.css` 5 (listed in `no-side-stripe-places.md`), `style_designer.css` 0, `workspace_guest.css` 0, `ws_today.src.css` 0, `pg_visitors.src.css` 0 counted against a baseline of 2. SS6 takes the rest down.
- The Design examples screen draws no bar of its own; its "Workspace list row" pattern shows the side menu's `.ws-channel-link.active` (raised fill, no edge).

Related: docs/memory/ui/no-side-stripe-places.md, docs/memory/ui/look-check.md, docs/memory/ui/look-design-examples.md
