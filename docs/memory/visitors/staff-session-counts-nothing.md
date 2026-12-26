---
name: staff-session-counts-nothing
description: Staff who browse as a customer ("Log in as User", ghost) run no Google tag, no script marked for the cookie notice and none of the site's statistics; which doors ask, what still goes out, the price
module: consent, seo, site_search_stats, auto_dialog_counts, experiments, widgets
---

## What does not run in such a session?
- One gate, `pg_consent_staff_session($_SESSION['software'] ?? null)`, asked at nine doors. What staff do for a customer is no visit, and nothing of the customer's leaves the site by a staff member's cookie answer.
- The Google tag with the receipt's purchase event (`get_page_content.php`).
- Scripts marked `data-pg-consent`: `pg_consent_finish()` makes them inert (`pg_consent_stop_marked()`) after the notice listed them; with the notice off too.
- The visitor row (`init_tracking()`) and the page views (`update_visitor_page_data()`).
- Site search and result clicks (`pg_site_search_countable()`), pop-up counts (`pg_auto_dialog_count_allowed()`), article views (`pg_sw_should_count_record_view()`).
- The page speed script: left out by `get_page.php`, as its request opens no session.
- Page experiments (`pg_experiment_request_context()`).
- Page clicks (nobody signed in) and the visitor journey (`lead-journey-store.md`) stopped before.

## What still goes out?
- Architect (2026-12-25): unmarked pasted code goes out as written, as it does to everybody: a chat box, a font and a pixel cannot be told apart, and no list of hosts is kept. A site marks its pixel to have it stopped.
- A Google tag the site pasted runs, but hears "denied": the Consent Mode default of the page, and `pg_consent.js` by the notice's `data-staff`. The answer stored in the staff browser stays and counts again after the session.
- Marked video players stay: they are the page's content.
- The notice is drawn as for the customer.

## What is the price?
- A shop that counts its revenue by the browser's tag alone misses the orders staff place for a customer there.
- An experiment's page shows staff the live page, not the variant the customer sees, as for signed-in staff.
- No visitor row means no tracking, campaign or affiliate code is taken from an address opened in such a session.

## And a panel user signed in as themselves?
- Unchanged: the tag, marked scripts, the visitor row, page views and article views run for them; site search, pop-ups, page speed, clicks and experiments do not. Changing it moves every running site's figures, so it is the owner's to decide.

## Can the page cache mix the two?
- No: a session with either flag is not anonymous (`pg_page_cache_session_anonymous()`), so its page is not kept, and its `pg_nc` mark has the router draw the page anew.

Tests: `tests/staff_session_tags_test.php`, `tests/consent_js_revoke_test.php`. Related: docs/memory/platform/cookie-consent-notice.md, docs/memory/visitors/site-search-rollup.md
