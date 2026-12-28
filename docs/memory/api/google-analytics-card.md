---
name: google-analytics-card
description: GA4 dashboard card (widget 32, #3275): purpose google_analytics, property pick on its Connections page, batchRunReports cached by an hourly job, state in a sealed service entry
module: google_analytics
---

## What does it do?
- A site Google account connected for the purpose `google_analytics` (model A, scope `https://www.googleapis.com/auth/analytics.readonly`) picks one GA4 property on Google Analytics' page of Connections (`connections.php?service=google_analytics`, CX11b; saved by `pg_ga_save_from_screen()`, `ui/connections-google-analytics-page.md`). The list comes from the Admin API `accountSummaries` (`pg_ga_properties_from_api()`).
- The dashboard card "Google Analytics" (`widget_32.php`, wide) shows active users, sessions, views, key events and engagement rate for the 28 days to yesterday against the 28 before, the last 7 days of active users as bars (with a visually-hidden table), the top 5 pages by views and the top 5 sources (`sessionSourceMedium`) by sessions. Decided in #3180.
- The new dashboard's Google Analytics card (`includes/dashboard/v2/cards/ga.php`) draws the same kept report; its part "Top pages" (off at first) shows the first five pages with their views (`ui/dashboard-v2-content-cards.md`).

## Where is the state, and why no column?
- No schema by decision (#3180). Connection id, property id and name, `fetched_at`, `fetch_error` and the last parsed report are one sealed value: `pg_connect_service_put('google_analytics', …)` (a `connect_accounts` row with provider `service`), typed by `pg_ga_state_parse()`. Without `ENCRYPTION_KEY` nothing can be connected, so nothing is stored either.

## When is Google called?
- One `properties/<id>:batchRunReports` call (four `runReport` bodies from `pg_ga_report_requests()`: totals with two named date ranges `current`/`previous`, daily `date`, top `pagePath`, top `sessionSourceMedium`) by `pg_ga_refresh()`.
- `google_analytics_job.php` (cron entry `google_analytics_job`, hourly, light lane) reads again once the last good report is older than `PG_GA_TTL` (6 h, `pg_ga_due()`); choosing the first property brings the job (`pg_ga_job_switch_on()`, `platform/scheduled-job-joins-once.md`), any choice reads at once; "Read the figures now" forces it. The card only draws the kept report.
- A reading saves its result only while the property it read is still chosen (`pg_ga_state_merge()`): one finishing after a change or "stop" writes nothing (#13785).

## How are the figures shown?
- A failed reading keeps the last report; both cards then say "The Google Analytics figures could not be read: …" (`pg_ga_failure_text()`) beside it, above widget 32's figures and under the new card's dates (#13785).
- A failure writes no `fetched_at`, so the next hourly run reads again; a disconnected account is said at once (`google-analytics-hunt.md`, #16928).
- The new card's "Traffic sources" bar: shares of all the period's sessions, the sources past the first three and the ones the report does not list folded into "Other" (`pg_dashboard_v2_source_shares()`, #13785).
- `pg_ga_card_figures()`: counts with their change as a fraction (`null` when the period before had none, no percentage drawn), the engagement rate in percent with its change in percentage points (`{var:1} points`). Signs sit outside the translated `{var:1}%`, each change carries a visually-hidden "Against the 28 days before" (`ui/dashboard-hover-figures.md`).

## Who sees it?
- Registry `show`: role < 3 or `manage_visitors`, and a property chosen (`pg_ga_linked()`); before that running sites see nothing new on the dashboard. The footer link to the settings shows only below role 3.

## What is not verified?
- Tests: `tests/google_analytics_test.php` (request bodies, parsing, rounding, empty property, cache window, property list, state). The live run needs the Google Analytics Data API and Admin API enabled in the Google Cloud project of the site's OAuth client and a GA4 property; checked on dev by the owner.
