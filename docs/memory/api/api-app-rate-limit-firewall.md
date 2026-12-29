---
name: api-app-rate-limit-firewall
description: Application Access, "Requests per minute": the firewall's All Requests limit holds an address before the application's own; the line that says so and when it shows (#22632)
---

## Which limit holds an application?
- Both: the firewall's All Requests (`waf_rate_limit_requests`, 300 a minute an address by default) at the router, before any key is known, then the application's own (`api_apps.rate_limit_per_min`, 1 to 6000, 120 by default). Where the first is counted stays (`workflow/decisions-made-waf.md`).
- Two applications on one server share the firewall's number. In Block mode an application set to 1000 got 300 answers of 330 calls in a minute, the rest 429 from the firewall (rule `rate-global`).

## What does the screen say?
- Application Access, under "Requests per minute" of an application's window and of New application: while the number typed is above All Requests, which limit holds, its number and where it is changed (Site Settings › Firewall and HTTPS › Limits › All Requests). It is a link only for a person who may open that screen (`pg_settings_may_open()`), in a new tab, so nothing typed is lost.
- No line while the firewall refuses none for their number: switched off, Monitor mode, or Rate limiting off (`api_app_rate_site_limit()`, `includes/api/app_rate_note.php`).
- `rateNotes()` in `assets/js/api_app_access.js` shows and hides it on typing and when a window is filled (`refreshAll()`). It stands in a `role="status"` box; `aria-describedby` would read a hidden line out too.
- Tests: `tests/api_app_rate_note_test.php`.
