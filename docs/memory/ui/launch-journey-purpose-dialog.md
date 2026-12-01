---
name: launch-journey-purpose-dialog
description: The dialog "What is this site for?" of the set-up card: its choice cards, "Choose" with nothing picked, a failed save, and the card head's own "steps done" key
module: launch_journey_site
---

## How is the dialog drawn?
- `purposeDialog()` in `assets/js/pg_dash_cards_launch.js`, texts from `pg_dashboard_v2_launch_labels()` (`includes/dashboard/v2/cards/launch.php`). Eight choice cards of the Design examples (`.pg-start .pg-start-choice`, an icon tile, the name in `strong`, `.pg-start-mark`), one a row on a phone, two from 576 px; "Choose" the fill, "Later" quiet.
- Until PR #12426 they were bare radios beside unframed text (no `.pg-start-choice`), unlike board C of `first-day-drawing.md`.

## When does it open by itself?
- Once per page while no purpose is stored, when the card is drawn, but never over another dialog: `dialogInTheWay()` keeps it back while the address is `#settings` or `#settings/…` (the Site Settings fragment may still be loading) or `pgUI.anyOpen('dialog')` is true.
- Closing Site Settings redraws the card (the `close` listener on `#pg_settings_modal`) and the question comes then. Another dialog closing does not redraw: the question waits for the next visit.
- Until PR #12752 (issue #12719) it opened on top of Site Settings opened from a link (`welcome.php#settings/seo`, a "Do it", `pg_settings_link()`), blocking it on every visit. Test `tests/launch_purpose_waits_test.php` runs the card in Node.

## What does "Choose" do with nothing picked, or when the save fails?
- Nothing picked: the note "Pick what the site is for first." under the cards, and focus on the first radio. A failed save: "The change could not be saved." or the server's message; "Choose" is enabled again.
- Both notes are scrolled into view (`scrollIntoView`, nearest): on a phone they sit below the scrolled cards and were not seen (PR #12426).

## Why does the card's head have its own key?
- "{var:1} of {var:2} done" is also the Workspace's bulk progress, translated "{var:2} kayıttan {var:1} tamam" (records): the card read "8 kayıttan 1 tamam". Since PR #12426 `pg_launch_journey_card()` says "{var:1} of {var:2} steps done", the key the agency summary page already used. Test `test_launch_journey_card_head_counts_steps`.

Related: docs/memory/ui/launch-journey-setup-card.md, docs/memory/ui/first-day-drawing.md
