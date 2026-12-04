---
name: screen-toolbar-phone-rows
description: Below 768 px the shared screen toolbar (.pg-toolbar-rows) is a head row and a scrolling tools row that never wrap; the classes hand-written bars take
module: output
---

## What is the rule, and why?
- Owner (2026-12-04, agent channel poll 32): below 768 px a screen's buttons never pile; the rule in full: PR #13292. Issue #13283, PR #13303: the shared bar took three to nine rows on 72 screens at 360 px.

## How is the bar drawn?
- A bar of `pg_screen_toolbar()` is `nav.pg-toolbar.pg-toolbar-rows`, drawn in the order of a phone's rows: `.pg-toolbar-head` (primary, the search item carrying `.pg-toolbar-search`, overflow), `.pg-toolbar-tools` (secondary, a grow made of controls, the rest of the search slot: sort, filter selects; view), then a grow of words. An empty row is not drawn.
- Overflow items: one opening a menu (`data-bs-toggle="menu"`) ends the head; a plain button or link (Audit trail's exports, Sends' Run now) ends the tools row, or it crowded the head past the screen.
- No primary and no search but a ⋯ menu (View Order): the tools row sits inside the head, before ⋯, as one row.
- A grow is a tool when its markup holds `select`, `input`, `button`, `textarea`, `form` or `.pg-seg` (Campaigns' and Sends' filter tabs, a period navigator).

## What does a phone show?
- Below 768 px the head is one row that never wraps (the search takes the room left; with no search ⋯ sits at the right end); the tools are one row that never wraps, scrolls sideways and draws no scrollbar; a fact grow keeps its own line, an empty grow is hidden (`:empty`). No `order`, so Tab follows the rows as drawn (WCAG 2.4.3).
- A menu in the tools row: its `.pg-menu-wrap` is `position: static`, so the menu hangs off the bar (`position: relative`) and opens under it, never clipped by the scrolling row.
- Pinned by `tests/screen_toolbar_test.php` (markup) and `tests/toolbar_narrow_order_test.php` (CSS).

## What about 768 px and up?
- From 768 px up the rows and parts are `display: contents` and each slot's part (`.pg-toolbar-part.pg-toolbar-at-1` to `-7`, the grow 3) takes its old place with `order`: the wide bar looks as before. `reading-flow: flex-visual` makes Tab follow that drawn order in Chromium; Safari and Firefox tab in the phone's row order there.

## Why the phone's order in the markup and `order` on a wide screen?
- Architect (2026-12-04): decision A on PR #13303. B (the wide bar in the phone's order) was not taken: the wide bar's slot order is the owner's (`workflow/decisions-made-product-14.md`) and nothing changes from 768 px up. C (the wide order in the markup, the phone rows placed by grid) was not taken: a screen reader and Tab would cross between the two rows on the width the rule is for. A's gap is bounded.
- Open: in Firefox and Safari (no `reading-flow`) Tab on a wide screen follows the phone's rows; #13309 closes it with the same classes.

## Which classes does a hand-written bar take?
- A hand-written bar (issues #13285, #13286, #13287, #13290) takes the same classes: `pg-toolbar-rows` on the bar, the two rows `pg-toolbar-head` and `pg-toolbar-tools`, each slot's controls in a `div.pg-toolbar-part.pg-toolbar-at-N` (N = slot place) when the wide order differs from the markup.
- A hand-written row's controls sit in a `div.pg-toolbar-part` even with no `-at-N` (All Orders): `#button_bar .pg-toolbar-part > …` gives its forms and groups their inline-flex shape, and parts and rows pass the bar's `gap` on, or a period navigator stacks (#13286).
- #13286: Offers, Products, Returns, Key Codes use `pg_screen_toolbar()`; All Orders is by hand. Offers' chips are its secondary slot: wide, its search now sits beside ⋯.
- A bar without `.pg-toolbar-rows` keeps the old phone rule: `.pg-toolbar-grow` and `.pg-toolbar-search` a full line each at their markup position.
- `order` below 768 px drew parts lower than Tab reached them; removed in #3513 (`tests/toolbar_narrow_order_test.php`).

Related: ui/admin-screen-toolbar-rules.md, ui/admin-screen-toolbar.md, ui/toolbar-phone-fit.md
