---
name: speed-census-record-button
description: What the Workspace button costs a record's screen (ws_record_button(): 29 queries, half the CPU, 360 KB) and what can wait until its drawer opens; the customer card's journey asks the folder right once a form
---

Measured as [[speed-census-workspace]]; the other causes are in [[speed-census-workspace-cuts]].

## What does the Workspace button cost a record's screen?
- `ws_record_button()` (`includes/workspace/screen.php`; no open PR on it) asks 27 to 29 queries on every opening, whatever the number of rows: the drawer's settings are drawn with the button though nobody has clicked it.

| Screen | Queries with → without | CPU ms | Page KB |
|---|---|---|---|
| Edit Contact | 135 → 107 | 29 → 15 | 594 → 235 |
| Edit User | 199 → 170 | 32 → 17 | 623 → 263 |
| Edit Product | 135 → 111 | 36 → 22 | 748 → 389 |
| Submitted form | 115 → 89 | 29 → 15 | 572 → 213 |
| Product group | 106 → 80 | 32 → 17 | 672 → 313 |
| Offer | 90 → 63 | 27 → 12 | 577 → 217 |

## Which of its queries does the button need?
- Three: the reader's `ws_profiles` row (`ws_viewer()`) and two for the badge's count (`ws_record_ref_count()`: `ws_refs`, the customer's channels).
- The other 26 belong to `ws_screen_assets($viewer, 'record')` and can wait: `ws_scheduled_js_config()` 11 (contact groups, forms, channels, stages, languages, stock places, three SHOW COLUMNS, tax setting, e-mail), `ws_delegation_js_strings()` 5 (assistants), holidays 3, call settings 2, and one each for OneNote, bin days, quiet hours, the person's status and `ws_ai_made_script()`.

## What is the cut?
- Send the button, its count and `ws_record_loader()`; let the loader fetch the `ws-config` JSON with the script at the first click, as it already does with the script files. Expected: 26 queries fewer, half the CPU and about 355 KB less on each of the 18 or so screens. The JSON is 353 KB: 211 the words (`strings`), 127 `scheduled`.
- `ws_record_drawer_assets()` (the visual designer) uses the same settings and gains the same way.

## Does the customer's journey ask the folder right for each form?
- On the Workspace customer card, yes, for a reader with the user role: `pg_lead_journey_card()` calls `ws_viewer_folder_open()` a form, which walks up the folders. Queries with 0, 1, 10 and 45 forms: 6, 13, 61, 244 (folders up to six deep).
- `pg_lead_journey_editable_folders()` of #20846 serves it: 5, 7, 7, 7 queries and the same rows. It gave the answer of `pg_folder_edit_access()` for all 39 folders tried: own right, inherited, a right of 1, the root, 0 and a missing one.
- In the API, no: `api_lead_journey_rights()` reads the folders once (`get_folders_that_user_has_access_to()`): 3 queries for the rights and 5 for the journey, with 0 or 45 forms. It needs no change; its answer was the same for the 39 folders too.
