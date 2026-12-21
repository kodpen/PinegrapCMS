---
name: settings-card-chrome
description: Settings dialog visual details: no acrylic glass on it, the pg-alert-dismissible padding rule and the gap between cards.
---

## How does the settings dialog look with the acrylic effect on?
- As with it off: opaque surfaces, the side column on `--pg-surface-menu`, the card's own dialogs (`#pg_settings_modal_extras`) on the dialog surface, the scrim `--pg-scrim` with no blur. Appearance -> Transparent Acrylic Effect frosts only menus and popovers (`.menu.backdrop`, `.popover.backdrop`).
- Why: the owner reported the window lagging on open with the page blurred behind it (issue #17207); the frosted side column (20 px light, 100 px dark) and the lighter `rgba(0,0,0,.25)` scrim, keyed on the body class `pg-settings-open`, were removed with that class.

## Can `pg-alert-dismissible` carry `py-*`?
- No. Bootstrap 6 has no `alert-dismissible`; the panel's `pg-alert-dismissible` (shell rules in `backend.src.css`) keeps v5's: `padding-right: 3rem` and the `.btn-close` placed absolutely at the top right with its own padding (`1.25rem 1rem`). Shortening the alert pushes the button out of the box.
- On info alerts without a close button `py-3` (v5's `py-2`, same 0.5rem) is fine.

Related: docs/memory/ui/settings-card-row-layout.md

## How wide is the box a switch opens inside a card?
- `.pg-set-card .collapse.popover` is `width: calc(100% - .3rem)` (its max-width); elsewhere it stays `max-content`. Sized to content, the Tax box of E-Commerce › Store ended at 513 px and the Shipping box at 676 px, and switches inside them did not line up (#5028).

## Why do long category names wrap in the section list?
- `.pg-sm-link span` wraps (`overflow-wrap: anywhere`) instead of an ellipsis: at tablet width the list is 12rem and names were cut ("Güncellemeler ve Bak…") with the full name shown nowhere; its tooltip holds the description (#5028).

## What keeps the gap between two cards?
- The cards' container: `.pg-settings-body` is a flex column with `gap: 16px` (look A, #8952) (`backend.src.css`, "The cards of a category screen"), on the page (`#pg_settings_sections`, `includes/settings/screen.php`) and in the dialog (`#pg_settings_modal_pane`, `includes/settings/modal.php`).
- An element that draws nothing (a card's inline `<script>`, a hidden Connect form, a card the filter hides with `d-none`) takes no part in a flex gap; one that draws gets the same gap as a card.
- The gap was a top margin on a card right after another card. Cron Jobs ends in an inline `<script>`, so Backups on "Updates and maintenance" touched it (owner, #8677). A gap is never set on a card again; `tests/settings_card_rows_test.php` fails on the old rule.
