---
name: log-screens-shared-filters
description: Performance Log, Firewall Log and Sends share periods, filter check and address (log_filters.php), pg_filter_select() and the report figure cards
module: log_filters
---

## Which helpers do the log screens share?
- `includes/fn/log_filters.php`, pure, loaded with `require_once` where it is needed (`tests/log_filters_test.php`):
- `pg_log_periods($days)`: the rolling periods, days => label; 1, 7 and 30 unless asked, Sends asks for 90 too.
- `pg_log_filters_checked($input, $choices, $defaults)`: a value that is not one of the choices, or is an array, becomes the default. The free search is not a choice: the screen cuts it itself.
- `pg_log_filters_set($filters, $defaults)`: only what differs from the default; `pg_log_filters_url($file, …)` writes the address from it, `pg_log_filters_hidden(…, $own)` the hidden fields of a GET form.

## What does a screen give itself?
- Its filter names, choices and defaults, so its address keeps its names and stored links and mails open the same rows: `range`, `area`, `search`, `slow_sort`, `slow_dir`, `mem_sort`, `mem_dir` (Performance Log), `pg_waf_log_list_defaults()` (Firewall Log), `pg_messages_sends_defaults()` (Sends).

## How are the filters drawn?
- Period, area, category, source and state are `pg_filter_select()`: each is a form of its own that sends itself on a change and carries every other filter (`keep` = all filter names). Give an icon and a label, or the select has no visible name.
- The search is a form beside them with the other filters as hidden fields. Text typed there but not sent is not carried when a select changes; before, one form held all three.
- Below 768 px the controls are one row that scrolls sideways (`phone-bars-one-row.md`).

## How are the figures drawn?
- `pg_report_figures_html()` with `pg_report_view_figure()` on all three. It escapes the figure itself, so a read that failed passes the character "—", not `&mdash;`. Sends keeps its `div.pg-messages-figs` around it for the space below.

## Where does Clear on the Performance Log land?
- On the view it was sent from: the dialog posts to the filtered address and the handler redirects to it, like the Firewall Log. The filters are therefore read above the handler.

## What changed for a person?
- The Firewall Log's "Filter" button is a search button; period and category need no button. An address sent with a default value (`?range=7`) still opens; the screens' own links leave it out.
