---
name: google-analytics-state
description: Google Analytics' state as one line of two parts, the tag and the GA4 figures' account, the same on the Visitor Tracking card and Connections (PR #14792)
module: google_analytics
---

## What state does Google Analytics show, and where? (PR #14792, issue #14758)
- One line of two parts, the same on the Visitor Tracking card, the Connections row and the Status of `connections.php?service=google_analytics`: "Tag on · figures not connected", "Tag on · figures connected", "Tag off · figures connected", "Tag off · figures not connected", and "… · figures need attention" when the figures' Google account must sign in again.
- `pg_ga_two_part_state($tag_on, $figures)` (pure, `includes/fn/google_analytics.php`) gives the words, the tone and the row state: attention (amber) for an account to sign in again, connected (teal) while the tag or the figures are set up, else not connected (gray). The tag part is the switch on with a valid tag ID; the figures part is the registry row `google_analytics` (a Google account for that purpose), read by `pg_ga_figures_state()`.
- Before: the card said "Connected" for the tag, Connections "Not connected" for the same site with no account (`decisions-made-product-199.md`). The Data inventory counts the tag as before.
- `privacy.save.php` no longer writes `google_analytics`, `google_analytics_web_property_id` or `stats_url`, so saving the card cannot empty them. `includes/settings/privacy_analytics.php` and its hidden Connect form are gone.
- Old anchors `google_analytics`, `google_analytics_web_property_id`, `stats_url`, `ga_property` land on `pgset-analytics` (`pg_settings_legacy_anchors()`).
- Registry: `place` `connections.php`, `found_at` `#settings/privacy/pgset-analytics`. no service was added (`pg_connections_count()`: `api/connections-registry.md`). The dashboard's Google Analytics card and widget 32 link to the page.

Tests: `tests/google_analytics_test.php`, `tests/connections_google_analytics_test.php`, `tests/settings_privacy_fold_test.php`.
