---
name: bug-hunt-areas-screen-dashboard-first-day
description: Screen hunt of the dashboard's first day (2026-11-29, PR #12426): "Write a post", "Set up your site", "What is this site for?"; opened, fixed, read clean
---

## Which area was it?
- `screen-dashboard-first-day` of `bug-hunt-areas-11.md`, held against `ui/first-day-drawing.md` board C, `ui/launch-journey-setup-card.md` and `ui/write-a-post-blog-form.md`.
- Opened on the sandbox (`welcome.php`, admin, new dashboard, no `launch_journey` row) at 1440 and 390 px, light and dark: the dialog by itself, "Choose" with nothing picked, a failed save (`api.php` answering 500), "Later", a purpose saved, the card with a 90-character step name, the greeting with the preset Blog.

## What was fixed? (PR #12426)
- The card's head read "8 kayıttan 1 tamam" (of 8 records): it now has its own key "{var:1} of {var:2} steps done". Test `test_launch_journey_card_head_counts_steps`.
- The dialog's purposes were bare radios beside unframed text: now the Design examples' choice cards.
- "Choose" with nothing picked did nothing visible: it now says so, and on a phone that note and a failed save are scrolled into view.
- "Must be fixed" was pushed to the row's end beside "Do it" on a wide card: it now stays beside the name, wrapping under a long one.

## What was read clean?
- "Write a post" opens `add_submitted_form.php?page_id=<BLOG form>` and is first in the Blog preset; "+ Add shortcut" offers it after the offer list. A saved purpose redraws the card; no PHP notice or console error on any state.
- Left as built: the card frame's own menu beside the card's "Set-up options" menu (two "…" one above the other), and no progress bar under the head, which board C draws; both are the frame's and the card's look, not faults of this area.

Related: docs/memory/workflow/bug-hunt-areas-11.md, docs/memory/ui/launch-journey-setup-card.md
