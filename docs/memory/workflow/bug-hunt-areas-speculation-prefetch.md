---
name: bug-hunt-areas-speculation-prefetch
description: The bug hunt of the Speculation Rules prefetch of menu links (2026-12-06): the one fault fixed (menu notes of e-mail renders), what was read clean and why most "extra address" finds are no fault
module: speculation
---

## Which area was it?
- The `<script type="speculationrules">` block of published pages: `includes/fn/speculation.php`, its splice in `get_page_content.php`, the notes of `get_menu_content()` and the Menu widget. Tests: `tests/speculation_rules_test.php`. Overview: `platform/speculation-prefetch.md`.

## What was fixed?
- Menu addresses noted by a render that gets no block. Only `pg_speculation_rules_inject()` took the noted list, and it runs outside e-mail and edit mode. A job drawing a page into many e-mails (membership warnings, recurring payment mails, Workspace scheduled sends) kept every menu link of every e-mail in memory; a page drawn after or around an e-mail listed the e-mail's links.
- Now `get_page_content()` takes `pg_speculation_mark()` at its start and, when it splices no block, calls `pg_speculation_forget_since()`: only what its own menus noted is dropped, so an e-mail sent while a page is drawn leaves the page's notes.

## What was read clean?
- `pg_speculation_path()` against anchors, other schemes, `//host`, user info, ports, upper-case scheme and host, dot segments, encoded `?` in page names, the software directory before and after the language prefix, file extensions, whitespace and quotes.
- `pg_speculation_pick()`: home by `/` and by name, the page shown, archived and non-public folders (the Recycle Bin and the Drafts folder are private to `get_access_control_type()`), the limit. The page table has no status column besides the folder.
- The acting widget list against every system widget kind: each one that signs in or out, holds a cart or order or shows an account is in `pg_sw_page_type_widgets()`, an `account_*` kind or `wishlist`.
- The block escapes `<`, `>`, `&` and quotes; the site's CSP allows inline scripts (`waf.php`), so the block is not refused.

## Why is an extra address in the list no fault?
- With `source: list` and `eagerness: moderate` the browser fetches only a listed address whose link the visitor points at. An address no link on the page carries (a commented-out navbar link, a stale note) is never fetched; `/about` and `/About` both listed is right, each link needs its own entry. Only an acting page that slips through would be a fault.
