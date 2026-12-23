---
name: log-screens-one-search
description: The log screens' search: Site Log and Audit trail use pg_list_table_search_box(), the Firewall Log has one box (the address's, a !word leaves rows out), pg_log_search_term() repairs the text
module: waf_log_list
---

## Which box does each log screen have?
- Site Log and Audit trail: `pg_list_table_search_box()`, the shared box of a list on the driver; it searches while you type and is not in the address.
- Firewall Log and Performance Log: a form in the toolbar whose `search` stays in the address, sent with Enter or its button.

## Why has the Firewall Log one box?
- It had two: the toolbar's (figures and rows) and one over the Recent Events card (rows only), with the same columns and labels. The second is gone; the first stays because the ban mails, Active Automatic Bans and the panel's links open the log with `?range=…&search=…`.
- The card's box left out the events holding a `!word`; the toolbar's looked for the text `!word`. `pg_waf_log_list_search()` now follows the driver's rule (`pg_list_table_search_where()`), so `curl !sqli-1` works in the one box and moves the figures too.
- What it costs: the text `!word` with its mark is not looked for any more; the word alone finds those events. A `!` inside a word is plain text.

## Who cuts and repairs the text?
- `pg_log_search_term($value, 200)` (`includes/fn/forms.php`): a byte that is no UTF-8 character becomes `?`, then trim, then 200 characters. An array or null is no term. The Firewall Log had the repair alone; an address with a broken byte printed the Performance Log's box empty.

Related: docs/memory/ui/log-screens-shared-filters.md, docs/memory/ui/waf-log-paging.md, docs/memory/ui/server-list-search-negation.md
