---
name: bug-hunt-areas-google-reviews
description: Bug hunt of Google reviews (2026-12-06, PR #13869): the reading and cache in google_reviews.php, its Connections page and the widget output; what was fixed and what read clean
module: google_reviews, widgets_google_reviews
---

## Which area and files?
- `includes/fn/google_reviews.php`, `includes/fn/widgets_google_reviews.php`, Google reviews' page on Connections (`connections.php?service=google_reviews`) and their tests. Hunted in PR #13869 `[iş] Bug hunt: Google reviews`.

## What was fixed?
- A review or place name with two caret pairs ("Lovely ^^ staff ^^ ok") lost the words between them on the site: the sweep of unanswered ^^tokens^^ ran over Google's text. Values are escaped with carets as `&#94;` (`pg_grev_escape_tokens()`), as the comments widget does.
- A read writes back into the entry as stored then (`pg_grev_state_merge()`), not into the copy the request began with. Before, a page or job read (up to 10 s, the job one language after another) wrote the old key and Place ID back over a Disconnect or a new key saved meanwhile, and put another language's fresh answer back to the old one.
- The job read every language ever cached once an hour for good, as its own reads renewed `fetched_at`: a bot on a language prefix or a language taken off the site cost a billed Google read each hour. The job now reads only languages a page asked for within `PG_GREV_KEEP` (`asked_at`, `pg_grev_job_due()`); a page renews its ask at most hourly (`pg_grev_ask_stale()`).

## What read clean?
- Escaping of every row and static token, https-only links and photos, five reviews at most, the key only in the `X-Goog-Api-Key` header (never in the address, the log line or a screen), the password box never drawn back, the Integrations gate on the page and its writes.
- A failed, error, truncated or non-place answer keeps the last good copy until `PG_GREV_KEEP`; the failure is logged once. A changed key or place empties the cache; an unchanged Save keeps it.
- The review invitation's link (`rawurlencode()` of the Place ID) and the Site Settings card.
