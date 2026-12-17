---
name: count-in-filled-button
description: How a count badge (.pg-count, .pg-seg-count) is drawn inside a filled button (pg-button-fill, pg-icon-button-fill, btn-solid): the button's own text colour on a tint of it; why, where it is shown
---

## How is a count inside a filled button drawn?
- `.pg-count` and `.pg-seg-count` inside `.pg-button-fill`, `.pg-icon-button-fill` or Bootstrap's `.btn-solid` (any theme) take `color: inherit` and `background: color-mix(in srgb, currentColor 22%, transparent)`: the button's text colour on a tint of the same colour.
- One rule in `backend.src.css`, after `.pg-count`. Markup stays as it is: put `<span class="pg-count">N</span>` after the label, as on a quiet button.
- `currentColor` follows the button, so hover, the disabled fade (0.5), the save bar's solid disabled look and both themes (`--pg-on-accent-fill` white in light, dark ink in dark) need no rule of their own.

## Why?
- `.pg-count` is made for a count beside a title or on a quiet button: a 9% grey fill and `--pg-fg-2` text. On the accent fill the number was a faint grey, almost invisible.
- Symptom (owner screenshot, 2026-12-17): Translations' "Translate pending" (`#pg_tr_update`, the count `.pg-tr-pending-count`, kept up by `assets/js/translations.js`) showed no readable number.

## Where is it shown?
- Design examples › Buttons: a filled "Translate pending" with a count, the same disabled, and a quiet "Approve all" with a count.

## Which other counts were checked?
- On quiet buttons, titles, list rows and tab thumbs (light surfaces, unchanged): Translations' "Draw the waiting pictures" and "Approve all", the bell's title, advanced filter titles, Connections' group and field labels, Queue desk, application programme conflicts, legacy-to-designer plan, Workspace activity, notes versions, doc head menu, page card, flow links, highlights, side unread, every `pg-seg-count` in a `pg-seg-item`.
- Accent badges that are fills themselves (`.ws-bar-count`, `.ws-count-mention`, main menu badges) sit on quiet or menu surfaces, not on a fill.
- No other filled button (`pg-button-fill`, `btn-solid`) in PHP or JS carries a count today; a new one is covered by the rule.
