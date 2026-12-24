---
name: browser-prints-right-to-left
description: Papers the browser prints (order summary, signature receipt, posters, certificates, slips) on a right-to-left paper: which take dir, how a Latin address keeps its order in an Arabic line
module: text_direction
---

## Which way is a paper the browser prints written?
- In the direction of its own language, the one `lang()` answers in while it is built, never the site's or the panel's by themselves: `pg_tr_dir_attr()` or `pg_guest_page_html_attrs()` on its `<html>`.

## How does a text of the other direction keep its order?
- `pg_rtl_isolate(h($value))` (`includes/fn/text_direction.php`): the one place for a name, an address line, a code, a telephone number or an amount on a paper.

Related: docs/memory/core/right-to-left-pages.md, docs/memory/ui/panel-printed-pages.md
