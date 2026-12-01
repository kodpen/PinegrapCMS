---
name: dashboard-card-gallery
description: Plan (owner 2026-12-01): the new dashboard's sketches as one set with a world map, four card styles, one menu behind a card's three dots, an edit bar that stays, eight new cards; steps DG1-DG9
priority: 6
---

## What is asked?
- Owner (2026-12-01, agent channel message 283, with a picture of a card's open three dots menu): useful new cards for the new dashboard; the Add card list's sketches do not belong together and "map" shows nothing like a map, so a simple world map and shapes that agree; new card themes; the bar with Cancel and Save stays in sight, scrolling up for every save is tiring; the three dots open options on one card and edit mode on the others, which leaves the person lost.

## Where is it drawn and described?
- The drawing: `ui/dashboard-gallery-drawing/gallery.html` with its dark and light pictures, eight boards. In words: `dashboard-card-gallery-screens.md`. Where the two differ the drawing wins; what neither says the worker asks of the architect (`workflow/architect-draws-new-part.md`).

## Which rules hold?
- The dashboard keeps its own drawn look (`workflow/decisions-made-panel-7.md`): every part reads the `--pgd-*` palette; nothing here is look A.
- No schema change: a person's style is the `style` of `dashboard_layout.look`. The four new styles are the new dashboard's alone: Site Settings > Appearance and the old dashboard keep `pg_dashboard_appearance_choices()` as it is, and `dashboard.widget_theme` never holds a new name.
- A new card shows only what no card shows (`ui/dashboard-old-new-parts.md`), reads through the functions its screen already has, bounded, and is offered to whoever may open that screen.
- Edit mode, its Cancel and Save, the grip and its keys stay. Outside edit mode a choice saves at once, as the period pill does (`ui/dashboard-v2-edit-mode.md`).

## Which steps?
- DG1 (S) The edit bar and the side panel stay in sight; "Unsaved changes".
- DG2 (M) One menu behind every card's three dots; Remove with Undo.
- DG3 (M) Card settings open on the card.
- DG4 (M) The sketch set: twenty kinds as SVG, the world map, each card's kind.
- DG5 (M) Card styles as a grid of faces; Paper, Outline, Tinted, Sunset.
- DG6 (M) Cards Site search and Not found (404).
- DG7 (M) Cards SEO health and Form submissions.
- DG8 (M) Cards Customers and Marketplaces.
- DG9 (M) Cards Bookings and Site chat.

## Which order?
- One after the other, DG1 to DG9: every step works on the dashboard screen and in `pg_dash.src.css`, `pg_dash*.js`, `gallery.php` or `cards.php`.
- Each step opens the dashboard on a sandbox, wide and phone, dark and light, and fills the PR's "Screen check".
- Details: `dashboard-card-gallery-steps.md` (DG1-DG5), `dashboard-card-gallery-cards.md` (DG6-DG9).

## What waits for the owner?
- Nothing. The drawing is posted under his message; his word on it corrects the drawing and these files. "Card themes" was read as the Look part's Card style; the eight cards are the architect's choice among what the panel already counts.

## What is not built?
- Cards that need a stored summary first: ERP cash and receivables (the aging read walks every open invoice), translation coverage.
- What other cards already show: sign-ins, backups and scheduled tasks (System Status), contacts, stock, reviews waiting for approval.
- E-mail campaign figures (no open or click is recorded); a shop subscriptions card (the name belongs to the unbuilt licence card, `workflow/decisions-made-product-21.md`).

## Close-out
- The architect deletes the four plan files once the steps have landed and checks `ui/dashboard-v2-card-menu.md`, `dashboard-v2-edit-mode.md`, `dashboard-v2-side-panel.md`, `dashboard-v2-looks.md` and `dashboard-v2-phone-look.md` against the PRs; the drawing stays.
