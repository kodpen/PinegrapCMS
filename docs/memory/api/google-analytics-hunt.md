---
name: google-analytics-hunt
description: Google Analytics bug hunt (PR #16928): receipt purchase currency, a disconnected account, retry after a failed reading, tag ID case; what read clean
module: google_analytics
---

## What did the hunt fix?
- The order receipt's `gtag('event', 'purchase')` named the base currency beside amounts a market order keeps in `orders.charged_currency`: now `pg_ga_purchase_event()` names the order's own (`pg_order_amount_currency()`), as the ad conversions hunt did for the Measurement Protocol. A receipt whose order is gone sends no event.
- A Google account disconnected after the property was chosen: both cards drew the old figures as current until the next reading (up to `PG_GA_TTL`, 6 h), and the Connections page lost "Stop using this property".
- Now the cards say "The Google account connected for Google Analytics is no longer there." at once (`pg_ga_failure_text($state, $has_account)`), the job records it on its next run, and the page keeps the property block with "Connect a Google account under Status, or stop using this property.".
- A failed reading (5xx, 429 quota, timeout) wrote `fetched_at`, so the job tried again only 6 h later: now only `fetch_error` is written (`pg_ga_reading_changes()`) and the next hourly run reads again. A lasting failure (a property the account lost) is asked of Google hourly.
- A tag ID typed in lower case (`g-abc123`) was stored and printed as typed: `pg_ga_tag_input()` stores it in upper case and `get_page_content.php` prints an older one in upper case.
- Tests: `tests/google_analytics_hunt_test.php`.

## What read clean?
- `pg_ga_state_parse()` on null, a foreign or a partial value; `pg_ga_state_merge()` against a property changed mid-reading; no encryption key (`pg_ga_ready()` hides the card and writes nothing).
- Property pick: every page of `accountSummaries` (up to 10 of 200), an account with no GA4 property, a hand-posted property the account does not offer (refused), CSRF (`validate_token_field()`) and the Visitors and privacy gate on both forms.
- The tag: script text and `javascript:` refused by `pg_ga_tag_input()`; the ID escaped in the address and the inline script; the consent hold and the cookieless default (`pg_ga_tag_runs()`).
- The report: missing rows, a zero period (`pg_ga_change()` gives null, no division), engagement in points; Google's error words clipped and escaped on every screen.
- The cards: role gate (below 3 or `manage_visitors`), the settings link only below role 3, the v2 card's texts drawn as text by `pg_dash_cards_visitors.js`, numbers through `pg_format_number()`.

## What was left?
- The 28-day window is counted in the site's time zone while GA4 counts days in the property's: with the property's zone behind, the last day can be the property's unfinished today until the next reading.
- A `UA-` ID is still taken although Universal Analytics no longer collects; the switch can be turned on with no ID (nothing prints, the state says "Tag off").
- With no encryption key the page asks to "set up the Google application first".
- The property list is asked of Google on each view of the page while none is chosen.
