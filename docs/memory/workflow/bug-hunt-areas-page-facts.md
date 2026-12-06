---
name: bug-hunt-areas-page-facts
description: Bug hunt of page facts (area 106, 2026-12-05): elements shown by the visit's facts and the page's record; nothing to fix in page_facts.php, one issue (#13420), what was read clean
---

## What was the area?
- `includes/fn/page_facts.php` and `tests/page_facts_test.php`: the visit facts, the page's record (publish, begin, end, values), the stored markers (`pg_page_fact_wrap()`, `pg_page_facts_resolve()`), the record value placeholders (`pg_page_record_bind_props()`, `pg_page_record_fill()`).
- The publishing widgets (`widgets.php`, `widgets_catalog.php`), `widgets_conditions.php`, `page_audience.php` and the call sites were read only to follow the values.

## What did it fix?
- Nothing in the area: no fault was found in `page_facts.php`.

## What became an issue?
- #13420: a converted common region (header, footer) and a designed pop-up are drawn after `get_page_content.php` gives the record slot back (`pg_page_record_end()`), so their record conditions read "not found" and their record values print empty. The fix moves the end in `get_page_content.php`.

## What was read clean?
- Escaping: a value is `h()`-escaped once; an address slot takes only `http(s)://` or `/`; placeholders are plain text that pass `h()` in an attribute; `strtr()` fills in one pass, so a value holding a placeholder is not filled again.
- Leaks: only `pg_sw_entity_fields()` tokens and, for a form record, the public `__field_<name>` values reach the slot; the widgets publish `null` for a record not found or not allowed.
- Markers: base64url specs hold no `>` or `:`, so the head ends at its own `-->`; twins pair in turn; a spec that cannot be read, an unknown token or operator, or a missing operand cuts the span; an open marker without its close shows its node.
- Facts: background draws (e-mail, search index, SEO score) are signed out with an empty cart; the cart count is the cart link's `SUM(quantity)` of active lines; a zero count is '' by the owner's decision, so `lt` on an empty cart is false.
- Begin and end: an e-mail drawn during a page keeps neither's record; the first published record counts.
- The editor's bindable props (text, alt, href, src) are the four the server fills; media `src` and `poster` are widget-only.

Related: docs/memory/designer/page-conditions.md, docs/memory/designer/page-record-values.md, docs/memory/workflow/bug-hunt.md
