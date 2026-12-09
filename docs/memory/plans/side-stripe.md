---
name: side-stripe
description: Plan (owner 2026-12-10): the coloured bar on the left edge of cards and rows leaves the panel, the Workspace and the designer's screens; three looks replace it, check_look counts what is left
---

## What is it for?
- Owner (2026-12-10, `workflow/decisions-made-product-197.md`): no card or row carries a coloured bar on its left edge. The bar said one of three things; each gets a look without it (`plans/side-stripe-recipes.md`).
- Read first: `ui/screen-composition-rules.md`, `ui/list-table-modern-look.md`, `workflow/screen-step-opens-screen.md`.

## What is a bar here?
- A rule that draws 2 px or more on the left or inline-start edge alone in a colour: `border-left`, `border-inline-start`, their `-width` with a colour, or `box-shadow: inset <n>px 0 0`.
- Not a bar: a quotation's line in the border colour, a drop line of a drag, a transparent edge kept for a hover, a gap in the surface's colour between segments (`pg_visitors.src.css`, `pg_image_editor.src.css`).

## What does every step keep?
- No schema change, no new text but a state's word where a bar was its only sign (`php tools/tr_add.php`).
- A look is taken from the Design examples screen, never drawn again in a place of its own. Dark and light, 360 px and a right-to-left language are opened by each step; the PR's "Screen check" names the screens.
- A state said by the bar alone keeps a sign a screen reader gets: the badge's word, or `aria-current` on a chosen item.
- The shown row's accent edge of the table lists stays until the owner answers (`decisions-made-product-197.md`).
- Bundles are built by the landing, never committed.

## Which steps?
Claim as `[plan:side-stripe] <id> — <topic>`. SS1 first. SS2, SS3 and SS4 share `backend.src.css` and go one after the other; SS5 is another file.

- SS1 (M) The three looks and the count. The Design examples screen draws "Chosen item", "Card of a kind" and "State badge" and loses its own bars; `tools/look_rules.php` counts bars per panel stylesheet (the definition above, with tests on small sheets), `check_look.php` keeps the count in its baseline. New `ui/no-side-stripe.md` with the looks and the count.

- SS2 (M) After SS1: the Workspace's cards of a kind in `backend.src.css`: `.ws-sa-card`, `.ws-link-card`, `.ws-sm-card`, `.ws-nb-msg-card`, `.ws-tag-card`, `.ws-pin-bar`, `.ws-open-bar`, `.ws-checkin`, `.ws-task-delegate-with`, the decision cards, and the guest and approval pages' twins (`workspace_guest.css`, `workspace_approval.css`).

- SS3 (M) After SS2: chosen items: `.ws-channel-link.active`, `.ws-person-row.active`, `.ws-nb-item.is-chosen`, `.ws-picker-item.ws-picker-next`, `.pg-settings-link.is-active`, the bell's `.pg-gather` lines.

- SS4 (S) After SS3: states: `.ws-item-urgent`, `.ws-cal-hot`, `.ws-msg-status`, `.ws-mail-unread`, `.ws-share-bar-open`, the Today screen's high and urgent tasks (`ws_today.src.css`), `.pg-guest-task`.

- SS5 (M) After SS1: the designer's own screens: the rules of `style_designer.css` and the bars written in `style_designer.src.js`, `style_designer_grid.js`, `style_designer_previewas.js`. The canvas and what a page shows are not touched.

- SS6 (S) After SS4 and SS5: close-out. Bars written in panel PHP screens (`marketplace_products.php`, `view_log.php`, `translations.php`, `includes/templates/edit_offer.php`, `includes/workspace/mail_compose.php`), the baseline at what the definition lets stand, `ui/no-side-stripe.md` corrected, this plan and its recipes file deleted.

## What stays out?
- Design templates and their block scripts, site widgets' output (`widgets_comments.php`, `reviews.php`), exported documents (`workspace_channel_export.php`, `workspace_notes_export.php`), `excel_reader2.php`.
