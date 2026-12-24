---
name: launch-summary-agency
description: The agency summary (SJ5): the "Agency summary" drawer (set-up card, Site Settings › General, bell), the customer's signed page launch_summary.php, text answers, the launch_answer bell line, withdraw
module: launch_summary
---

## Where is it?
- Code `includes/fn/launch_summary.php`; drawer `assets/js/pg_launch_summary.js` in `backend.min.js` (every panel screen), `window.pgLaunchSummary(labels)`, texts `pg_launch_summary_labels()`; panel action `launch_summary` in `includes/panel/dashboard.php` (general gate, token, role 0 in the handler; op `get` also answers `labels`); page `launch_summary.php` (root, in `waf_sensitive_scripts()`). Tests `tests/launch_summary_test.php`.

## Where does the drawer open?
- The set-up card's menu "Agency summary"; the button "Agency summary" in Site Settings › General › Organization (role 0, under the card's switch), drawn whether the card is open, hidden or closed; `#launch-summary` on any panel screen, on arrival or hash change. Tests `tests/launch_summary_site_settings_test.php`.
- Owner (2026-12-19): the summary also opens from Site Settings. Reason: once "Set up your site" was hidden or closed itself, the answers could not be read and the link not withdrawn while it stayed open (#16645, PR #16691).
- The drawer's ✕ on a line answered or holding files asks first (`remove_ask`); an unanswered line goes at once.
- Lines are rows of `launch_summary_lines` (`launch-summary-lines.md`), at most 50, a line at most 500 characters, an answer 5,000.

## What is the link?
- Token: HMAC-SHA256 of `launch-summary:<issued_at>` under `ENCRYPTION_KEY` (`pg_booking_key()`). Stored only as sha256 in the `summary` key of the `launch_journey` config_text row: `issued_at`, `hash`, `expires_at`, `withdrawn_at`. No schema; `pg_launch_journey_stored_change()` keeps the key.
- One link at a time: "Make a new link" (7, 14, 30 or 90 days, 30 picked) ends the old one; the URL is rebuilt from the key, so Copy works again later. A site with no key has no link (the drawer says so).
- "Withdraw link" (danger, confirm) sets `withdrawn_at`, keeping the hash so the page says "withdrawn". Both changes write a Site Log line.

## What does the customer's page show?
- `pg_launch_summary_link_state()`: `invalid` 404, `withdrawn` 403, `expired` 410 (secure card, one sentence), else the page.
- Shell `output_header_secure()` (as the juror page): no panel menu or top bar, not the site's theme; `output_header()`'s `hide_menu` still draws the panel's bar parts.
- One `.pg-card`: site name, "Set-up steps" ("{done} of {all} steps done"), "What we need from you": a text line with a textarea and "Send", a file line with its files and a file field (`launch-summary-file-lines.md`).
- The steps list (`pg_launch_summary_steps()`, pure): the done steps with a teal "Done" pill, then the open ones with a gray "Waiting" pill, each group in the set-up card's order. Name and state only, never a row's line, reason or setting's value. A step hidden on the card ("Not for this site") is not listed or counted. Owner asked for the open steps in `workflow/decisions-made-product-101.md`; LS1, PR #11399.
- An answer is a POST with the form token; an unchanged answer writes nothing ("This answer was already sent.").

## Who hears an answer?
- Bell action `launch_answer`, addressed (`target_user_id`) to the line's `created_by`, or to every administrator once that account is gone, disabled or no administrator (`pg_bell_readers()`).
- Its `reference_id` is the line, title the line's text, `form_id` the files a file line holds (0 for text); at most one per line an hour (`waf_rate_exceeded` scope `launch-summary-bell`). Its link stays `welcome.php#launch-summary`, which opens the drawer with or without the card (#16645); a closed drawer takes the hash off (#16639).
- No e-mail and no device banner.

## How was it checked?
- Sandbox, 1440 and 390 px; Copy and expired not clicked through.

Related: docs/memory/ui/launch-summary-file-lines.md, docs/memory/ui/launch-summary-lines.md, docs/memory/ui/launch-journey-setup-card.md
