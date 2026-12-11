---
name: dashboard-gallery-hunt
description: Bug hunt of the new dashboard's card gallery (add, remove, order) and its newer cards (#14995): the category and Recommended pills, the form rows' bar track, booking row titles; what read clean
---

## What did the hunt cover?
- The edit mode's side panel gallery (`pg_dash_panel.js`, `includes/dashboard/v2/gallery.php`): search, pills, Add and "On the dashboard · Remove", the Add card tile, removing every card, a failed Save. The newer cards: SEO health, Form submissions, Customers, Marketplaces, Bookings, Site chat.
- Opened on the sandbox at 1440 and 390 px, light and dark; Marketplaces, Bookings and Site chat (gated off there) were drawn through their renderers with sample rows, the longest names and empty data.

## Which category pills does the gallery offer?
- Only those holding a card the person may see: `pg_dashboard_v2_gallery_categories()` cuts `pg_dashboard_v2_categories()` to the visible cards' categories in `pg_dashboard_v2_config()`.
- Fixed (#14995): every category was sent, so Ecommerce on a site without the shop, or System for a person without Performance, opened on "No card matches this search." with no search typed.

## When does the Recommended pill show?
- While the preset on screen recommends a card the person may see (`syncRecommended()` on each list draw); hidden otherwise, and the gallery goes back to All when it was the pick. `.pg-dash-pill[hidden]` carries `display: none`, since the pill's `inline-flex` beat the attribute.
- Fixed (#14995): a preset whose Recommended list was cut to nothing gave an empty list under "No card matches this search."

## Why do the Form submissions rows share one grid?
- The "Content" tag widens a row's figure; on its own grid that row's bar track was shorter, so the blog's 8 drew shorter than its share of 13. The card's `.pg-dash-rows-list` is now one grid and each row a `subgrid` (#14995). The shared `pgDash.rows()` rule is unchanged for the other cards.

## What else was fixed?
- Bookings: a row cut to one line kept no way to read the rest; its time and service and its customer line now carry the whole text as `title`, as the Site chat rows do (#14995).

## What read clean?
- Adding (last, at its default width and period, focus kept on the row's button), removing from the gallery (no Undo in edit mode; Cancel restores), removing every card (the grid's empty line above the Add card tile), a failed Save (toast, edit mode kept, Save enabled again), search folding, no page or console error, no horizontal overflow at 390 px.
- SEO health, Customers (waiting line before the first rebuild), Site search, Not found (404), Packing, Recovered carts on the sandbox; Marketplaces, Bookings, Site chat with sample rows.

## What was left?
- The gallery's Add / Remove buttons are still `btn btn-outline theme-*`, not look A's `pg-button`: a look step, not a fault.
