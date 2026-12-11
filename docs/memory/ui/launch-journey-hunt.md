---
name: launch-journey-hunt
description: Bug hunt of the launch journey screens (2026-12-11, PR #15010): what was fixed on the go-live check, First week, Start here and hint lines, what read clean, what was left
module: launch_journey_path
---

## What was fixed?
- Go-live check on a phone: a long step line (the mail step's three DNS records) ran past the dialog; `.pg-dash-golive .pg-gather-line` now has `white-space: normal` and its text span breaks (`pg_dash.src.css`).
- "Fix" to a Site Settings section (`#settings/...`) now closes the go-live check first, then opens the settings; before, the check stayed open behind them and still listed the step once fixed (`goliveDialog()` `leave`).
- First week, Start here and agency summary rows use `pg-list-row-head-wrap`: a long name ("First order or form entry") was cut by an ellipsis on a phone.
- "Go live" with blockers left and "I know, go live anyway" unticked now shows the note "Some things must still be fixed. Confirm to go live anyway." (card label `confirm`); before only the focus moved.
- Hint line: "Don't show again" that fails shows "The change could not be saved." (`data-pg-hint-failed`); the bulb and text are one inner span, so on a phone the text no longer drops under a lone bulb.
- Tests: `tests/launch_journey_screen_test.php`.

## What read clean?
- Purpose dialog (choose, later, failed save note), set-up card rows and "Do it" column at 1,440 and 390 px light and dark, go-live confirmation with a failed save, "Go live" writing `live_at` and the Site Log line, First week rows, Start here for a new Manager, `GET /launch` (same rules as the card), `pg_launch_journey_go_live()` guards.

## Does Credit/Debit Card with no gateway count as payment live?
- No (#15025). Architect (2026-12-11, agent channel message 1621): with Credit/Debit Card on and no payment gateway connected, "Payment live" is not done; with the card off and only bank transfer or cash on delivery on, the step reads as before. Reason: a shop that offers card payment and cannot take it is not ready to go live.
- Before, the sandbox install (card on, no gateway chosen) read the gateway mode `live` and showed "Payments take real money" as done.
- Now `pg_launch_journey_payment_classic()` gives the card with no gateway the driver `''`; the rule answers a blocker, reason `no_gateway`, line "Cards are on but no payment gateway is connected", "Fix" to the Payment methods card (`#settings/commerce/pgset-payments`), where the Payment gateway is chosen. Tests: `tests/launch_journey_test.php`.

## What was left?
- Broken internal links counts `seo_issue` rows of every entity type while the line says pages and "Fix" opens the Pages filter: recorded as decided in `launch-journey-go-live.md`.
- First week facts never read "Could not be checked": `pg_dashboard_v2_chip_count()` turns a failed query into 0.
