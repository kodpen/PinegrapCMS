---
name: dashboard-v2-content-cards
description: New dashboard cards gsearch, ga, content, comments, files, activity: data sources, helpers shared with widgets 7, 18, 25, the parts Needs optimizing and Top pages, what was left out
---

## Where do the cards read from?
- `includes/dashboard/v2/cards/<id>.php`, drawn by `assets/js/pg_dash_cards_content.js` (content, comments, files, activity) and `pg_dash_cards_visitors.js` (gsearch, ga). Added in #4861.
- `comments`: `pg_dashboard_waiting_comments($user, $limit)` in `widgets/widget_25.php`, the widget's own query moved into a helper both call (scope as `view_comments.php`, binned pages left out).
- `files`: `pg_dashboard_files_where($user)` in `widgets/widget_18.php` (archived folders and the Recycle Bin out, design files only role < 2, contributors by granted folder; null = nothing granted). The ring sums `files.size` by type group; "free" comes from `disk_free_space(FILE_DIRECTORY_PATH)` and is left out where the host disables it.
- `activity`: widget 7's `pg_dashboard_activity_kinds()` with five rows a kind, its HTML rows turned into plain text (`pg_dashboard_v2_plain()`). Chips: Content = content changes, comments, campaigns; Form = forms, contacts; Team = users; Security = site log; orders only under All. A chip shows only when one of its kinds is open to the person.
- `gsearch`: `search_console.php` totals; periods 0/1/2 are 1, 7 and 28 days ending on `pg_gsc_latest_day()` (Google is two or three days late); its pill names them "Latest day", "Last 7 Days", "Last 28 Days" (`pg_dashboard_v2_card_periods()`, `dashboard-gsearch-card-hunt.md`).
- `gsearch` changes: average position's change is in places through `pg_gsc_position_change()`, "up N places" for a smaller, better number (`visitors/search-console-screen-messages.md`). Its link opens `search_console.php?days=7|28` on the card's span (`pg_dashboard_v2_gsearch_url()`, #12538); it has no Compare row: the change is always against the period before.
- `ga`: the kept 28-day report of `pg_ga_state()`. It cannot be cut to another period and has no average time, so the card's `period` is null and the fourth tile is views. Sources: three and "Other", whole shares adding to 100. The engagement rate's note comes from `pg_dashboard_v2_ga_rate_note()`, each wording a literal key (#12538).
- `content`: the four pages with the newest `page_timestamp` (binned left out; a contributor's filtered by `pg_folder_edit_access()`), state from `pg_page_is_draft()` and `publish_at` when the column exists, link `pg_page_edit_url()`. The picture is a drawn sketch, not a screenshot: no page thumbnail exists.

## What do the parts Needs optimizing and Top pages show?
- Both off at first (mechanism `dashboard-v2-card-parts.md`). Pinned in `tests/dashboard_v2_content_parts_test.php`.
- `files` part `optimize` ("Needs optimizing"): widget 18's list moved into `pg_dashboard_files_needs_optimizing($user, $limit)` (condition `pg_dashboard_files_optimize_condition()`, ceiling `pg_dashboard_files_large_image_bytes()` 3 MB), which the widget calls too. Read only on a card holding files.
- The pure `pg_dashboard_v2_files_optimize()` gives five rows at most, largest first: type tag, name (to the file window, `view_folders.php?file=N&window=1`), size (warning tone above 3 MB), and "Optimize this image" (`optimize.php?id=…&token=…&send_to=welcome`) only where `pg_dashboard_files_can_optimize()` says so, as the widget. Then "N more" to `view_folders.php?view=images`; with none, "Every image is optimized." in the good tone.
- `ga` part `pages` ("Top pages"): the first five of the kept report's `pages` with their views, ruled rows under the sources bar (`pg_dashboard_v2_ga_pages()`); with none, "Nothing counted in these 28 days.". No request to Google is added.

## What was left out?
- Comment Spam: `comments` has no spam state and no endpoint changes a comment, so Approve opens `edit_comment.php` (the rule "with no endpoint, open the record") and Spam is not drawn. A real Approve/Spam needs an endpoint and, for spam, a schema decision.
