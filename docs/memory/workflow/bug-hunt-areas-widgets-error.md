---
name: bug-hunt-areas-widgets-error
description: Bug hunt of the error page widget (2026-12-08): canonical and language links, long address on phones, IIS back link fixed; what read clean, what is left
---

## Which area was it?
- The error page system widget: which designed page a visitor sees for page not found and each other site error, the pick among several error pages, the flags per error code and during maintenance, the title, the back link, the requested address on the page, and what happens with no error page or a broken one. Files: `includes/fn/widgets_error.php`, its callers `output_error()` (`core.php`), `get_error_screen()` (`forms.php`), `get_page_content.php`.

## What was fixed?
- The designed error screen's canonical link and og:url named the error page's own address (/page-not-found) instead of the one asked for, unlike the legacy error page. The language pass builds the language switcher's links and the hreflang alternates from that address, so they led there too. `get_page_content.php` now takes `REQUEST_URL` whenever `pg_sw_error_context()` is set.
- A long requested address (a query string of campaign parameters) is one word that pushed the error page wider than a phone's screen. The renderer adds `text-break` to every element bound to `__requested_url` (`pg_sw_error_break_urls()`), so pages built before the fix change too. The starter tree has the class as well.
- On IIS the back link led to the page that had just failed: IIS hands the address over decoded (/ürün) while the referrer names it encoded. `pg_sw_error_back_url()` compares both encoded.
- Tests: `tests/error_page_test.php`.

## What was read and found clean?
- The pick: public folder only, home design first, then lowest id, binned pages left out (`system_page_pick_test.php`).
- The flags for 404, 503 with and without a maintenance block, other codes and code 0; the maintenance title.
- Escaping: an address typed with quotes or tags and a message with markup print once escaped (tried through the renderer); the back link refuses another host, a missing Host header and a protocol-relative path.
- A designed page that fails while it draws: `get_error_screen()` falls back to the legacy page once, never loops. A database error prints the bare message. No page at all: the secure header and footer.
- Opened directly the page answers 404; the page cache stores no 4xx answer; sitemap.xml leaves the page out.

## What is left?
- The requested address shows percent-encoded (/hakk%C4%B1nda). Showing it decoded makes the text a crafted link puts on the site's own page readable (content spoofing), so it was not changed; a product question.
- A `^^name^^` written in the address is filled or swept like a token: the visitor's address loses those characters. Harmless, not changed.
- A widget whose tree was never saved still takes over every error screen and prints an empty body. A widget is saved with its page, so not reached in practice; not changed.

Related: docs/memory/designer/error-page-widget.md, docs/memory/workflow/bug-hunt.md
