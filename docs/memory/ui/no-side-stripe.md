---
name: no-side-stripe
description: No coloured bar on a left edge: the looks that replace it (Chosen item, Card of a kind, State badge on Design examples) and the quotation line that stays
---

## What replaces the coloured bar on a left edge?
- Owner (2026-12-10, `workflow/decisions-made-product-197.md`): no card or row in the panel, the Workspace or the designer's own screens carries one. A bar said one of three things; each has a look on the Design examples screen (`design_examples.php`, `pg_look_examples_no_bar_sections()`), recipes in the "Look A: without a side bar." block of `backend.src.css`.
- Every place takes the look from there, never draws it again. The card or row keeps its size, padding and radius (the look is inset, nothing moves); colours are tokens; no look says its meaning by colour alone.

## Which look for which meaning?
- Chosen item ("Chosen item": a note in a list, a channel or person in a side list, a settings link): `.pg-chosen`, a light accent fill (`--pg-tint-select`, stronger than hover in both themes) and a 1 px inset frame in the accent; `.pg-chosen-fill`, the fill alone and the heavier name, for a side list's link without a frame. Hover stays the quiet fill. The item carries `aria-current="true"` (`"page"` for a link to a screen).
- Card of a kind (a decision, a shared note, a link preview, a check-in): `.pg-kind-card` (1 px border colour frame, `--pg-kind-radius` or the card radius), head `.pg-kind-head` with a `.pg-icon-tile` and `.pg-kind-name` holding `.pg-kind-label` (the kind's word in the tone's text colour) over the title; `.pg-kind-body` under it; the tone class (`.pg-tone-*`) on the card.
- A bar across a list's top (pinned, open) is `.pg-kind-strip`: full width, quiet fill, icon first, `.pg-kind-strip-text`.
- State ("State badge": urgent, high, unread, a log entry's level): `.pg-pill` with the state's tone and word beside the title ("Urgent" rose, "High" amber); with no room `.pg-state-dot` (8 px, `role="img"`, the word as `aria-label` and `title`); unread `.pg-unread-title` with `.pg-unread-dot` first; a message's status line `.pg-status-line`, quiet text, icon first.
- A state said by the bar alone gets a word a screen reader reads: the badge's word or `aria-current`.

## What stays on a left edge?
- A quotation: a forwarded message (`.ws-fwd`), the guest page's reply line over the writing box (`.pg-guest-reply`), a block quote, a mail signature, the quote in a sent mail (`mail_compose.php`, `#d0d7de` as mail takes no tokens): a 2 px line in the border colour, square ends, no radius, no frame. Never the accent or a state colour, hover included. A reply's answered message is a small framed box instead (`workspace/reply-box-channel.md`).
- A guide line of a nested list in the border colour (`.ws-side-subgroup`; the group's colour is on its icon tile), a drag's drop line, a transparent edge kept for a hover, a gap in the surface colour between segments (`pg_visitors.src.css`, `pg_image_editor.src.css`).
- The list tables' shown-row accent edge until the owner answers (`list-table-modern-look.md`, `decisions-made-product-197.md`).
- Out of the rule: site output (design templates, site widgets, the Messages node's "accent" look in `designer_messages.php`, `generate_system_theme_css.php`), exported documents, `excel_reader2.php`.

## Where are the rest?
- How bars are counted and the count now: `no-side-stripe-count.md`. Which places took which look: `no-side-stripe-places.md`. The designer's own screens: `designer/designer-screens-without-side-bar.md`.

Related: docs/memory/ui/no-side-stripe-count.md, docs/memory/ui/no-side-stripe-places.md, docs/memory/ui/look-design-examples.md
