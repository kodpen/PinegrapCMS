---
name: dashboard-card-gallery-cards
description: Plan dashboard-card-gallery: the eight new cards of steps DG6-DG9: each card's id, category, width, period, sketch, the functions and tables it reads, its gate and what it must not do
---

## What does every card step do?
- An entry in `pg_dashboard_v2_cards()` and `$built`, its gallery line and kind, `cards/<id>.php` with `pg_dashboard_v2_card_<id>()`, its renderer in a `pg_dash_cards_*.js`, strings through `tr_add.php`, a test of the data function's shape and gate, and `ui/dashboard-v2-<id>-card.md`.
- The gate is the screen's own access function. A missing table or a module switched off means the card is not offered (the readiness function named below).
- Money as the shop cards print it (`ui/dashboard-v2-shop-cards.md`); every list is bounded; nothing is counted that a screen does not already count.

## DG6: Site search and Not found (404)
- `sitesearch` (visitors, S, period Last 7 Days, sketch rows): `pg_site_search_figures()` and `pg_site_search_terms_sql()` for the top terms and the ones with no result (`includes/fn/site_search_stats.php`), ready by `pg_site_search_stats_ready()`. Gate as the Visitors screen; foot to its Site search section.
- `notfound` (visitors, S, no period, sketch rows): `not_found_log` through `pg_not_found_log_page_sql()` sorted by hits, last seen within 7 days, the Visitors audience as `view_not_found_log.php` applies it, five rows. Redirect is `pg_not_found_log_redirect_url()`. Gate as that screen. `hit_count` is a running total: a row says "times", never "this week".

## DG7: SEO health and Form submissions
- `seo` (content, S, no period, sketch gauge): the average `seo_score` and the counts of `pg_seo_pages_summary()` over the rows `view_pages.php` reads for it (that read made a shared function). Each row opens its Pages filter: `seo_sitemap_no_title`, `seo_sitemap_no_description`, `seo_no_h1`, `seo_img_no_alt`, `seo_not_calculated`. Gate: staff.
- `forms` (content, S, period Last 7 Days, sketch bars): `forms` counted by `page_id` over `submitted_timestamp`, the period before for the change, names from `custom_form_pages`, five rows; the unanswered count is `pg_submitted_form_list_waiting()`. Gate and a role 3's folders as `view_submitted_forms.php`.

## DG8: Customers and Marketplaces
- `customers` (shop, M, no period, sketch bars): the stored summary of `pg_customer_value_summary()` (`includes/fn/customer_values.php`), its 12-month tile and its months; an empty state until the first rebuild. Gate as `view_customer_report.php`. No names on the card.
- `markets` (shop, S, no period, sketch boxes): `marketplace_accounts` (state, last success and failure), the waiting and failed counts of `marketplace_sync_queue`, orders today by `orders.order_date` joined to `marketplace_order_map`; the reads `marketplace_settings.php` does inline made shared functions. Gate as that screen; not offered with no account.

## DG9: Bookings and Site chat
- `bookings` (team, S, no period, sketch timeline): `pg_booking_agenda_rows()` for today within `pg_booking_agenda_user_scope()`, six rows, and the count of requested bookings; ready by `pg_booking_ready()`. Foot to Bookings.
- `chats` (visitors, S, no period, sketch chat): the open site chats of `pg_chat_conversation_list()` (`chat.php`, loaded as `cards/engagement.php` loads it), those whose last line is the visitor's counted as waiting, with the wait since it. Offered while `pg_chat_site_enabled()`; on the timed refresh list of `pg_dashboard_v2_card_timing()`.

Related: docs/memory/ui/dashboard-v2-overview.md, docs/memory/ui/dashboard-v2-card-parts.md, docs/memory/ui/dashboard-old-new-parts.md
