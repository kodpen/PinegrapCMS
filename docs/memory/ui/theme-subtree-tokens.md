---
name: theme-subtree-tokens
description: A pane with data-bs-theme of its own drew its fields, cards and shadows in the page's theme; the tokens set again on [data-bs-theme], the rule and its test (#20168)
---

## Why did a dark pane in a light panel draw white fields?
- A `var()` in a custom property is worked out where it is declared and inherited worked out. Bootstrap 6 declares `--bs-btn-input-bg: var(--bs-bg-body)` on `:root` only, and the panel's `--bs-bg-body` is a plain colour that flips on `[data-bs-theme]`. The pane had its own body colour, and the page's field colour. The other way round, a light pane in a dark panel had dark fields (#20168).
- `light-dark()` alone does not have the fault: it is inherited as written and takes the pane's `color-scheme` where it is used. Only a token that reads, straight or through others, a token with a light and a dark value of its own does.

## Which tokens had it?
- `--bs-btn-input-bg` (every `.form-control`, check, combobox and one-time code box), `--bs-border-bg`, `--bs-fg-bg`, `--bs-accent-focus-ring`, `--bs-inverse-focus-ring`: they read `--bs-bg-body`.
- `--bs-box-shadow` and its `-xs`, `-sm`, `-lg`, `-xl`: they read `--bs-shadow-strength`, so `--pg-shadow` and `--pg-shadow-lg` had it too.
- `--bs-body-bg` and `--bs-card-bg`, the panel's own.

## Which rules had a like fault?
- A rule by a dark element anywhere around it (`[data-bs-theme="dark"] .x`, `html[data-bs-theme="dark"] .x`) also matches in a light pane of a dark page, or never in a dark pane of a light one: a select's chevron, the Workspace menu's icons and a flow box's group colour. They read the nearest theme now: `light-dark(light, dark)` for a colour; `--pg-select-chevron`, set in both theme blocks, for the picture, which Bootstrap's `select.form-control` reads too.
- Others of the kind (`html[data-bs-theme="dark"] …` for the dashboard, calendars, field tones) stay: no pane draws them. One that gets a pane is written this way.

## Where is a part drawn in the other theme?
- Design examples (both panes), the Page Design Studio's dark dialogs, menus and drawers, the AI writing panel in them, a survey's e-mail preview, the paper of an opened document. The studio's Pick a page and HTML / ZIP import dialogs had white fields in a light panel.
- `data-bs-theme` sets no text colour: a pane that is not a dialog or a card inherits the page's worked out `color`, and sets its own.

## What is the rule?
- A token made from another token is declared on `:root, [data-bs-theme]`, never on `:root` alone, when what it reads differs by theme. Bootstrap's own go into the unlayered bridge of `backend.src.css`, the panel's into the token layer.
- `tests/theme_subtree_tokens_test.php` reads `bootstrap.css` and `backend.src.css`, follows every token of `:root` to what it reads, and names each one that differs by theme and is not set again on a subtree. A Bootstrap update that adds one turns it red.

Related: docs/memory/ui/panel-css-tokens.md, docs/memory/ui/look-design-examples.md
