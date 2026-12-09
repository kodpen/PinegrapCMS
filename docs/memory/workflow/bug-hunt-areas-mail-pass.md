---
name: bug-hunt-areas-mail-pass
description: The mail pass bug hunt (2026-12-09): var() rewritten in links and alt text, a commented-out footer hiding the campaign footer, a head without its end tag; what read clean
module: mail_pass
---

## Which area was hunted?
- `includes/fn/mail_pass.php` (`pg_mail_pass()`, the clip size, the head style, the value check, the var() fallbacks, the tag pattern) and its two callers, `pg_email_campaign_design_body()` (`email_campaign_create.php`) and `pg_email_ready_design_html()` (`email_designs_ready.php`).

## What was fixed?
- A `var(--x, y)` in a link's address, an alt text, a title or a `data-*` value was rewritten as its fallback: a link like `?q=var(--a, b)` lost its query. Only style and presentation attributes (`style`, `fill`, `bgcolor` …) are written now (`pg_mail_pass_tag_vars()`).
- A footer block commented out in an HTML part (`<!-- <div data-pg-mail-footer>…</div> -->`) counted as the design's own footer, and its commented unsubscribe link satisfied `pg_mail_footer_has_unsubscribe()`: the campaign went out with no visible unsubscribe link. The pass now takes plain comments out; Outlook's conditional comments stay.
- A head without its end tag (`<html><head><title>…<body>`) got a second `<head>` before the body, and `<html>` with no body was wrapped in a second document. `pg_mail_pass_put_head_style()` puts the style at the start of such a head, or a head after `<html>`.

## What read clean?
- A body over 102 KB (`clipped`), a 2 MB data: picture, 200 KB code blocks and style sheets: no PCRE limit hit, nothing emptied.
- A var() with no value and no fallback stays as written (the program drops the declaration, as memory says); a fallback with `&quot;` or quotes; nested var() to five levels; a palette value that is no colour is never written.
- Turkish text, a pass run twice (same result), a body with no head, the footer words in text or attributes.

## What was left, and why?
- `clipped` and `bytes` are measured before the campaign footer and merge fields; no screen reads them yet, so no user sees a wrong figure.
- The preview's `[[…||…]]` pattern (`pg_mail_preview_samples()`) can span from a `[[` without a field to the next one; it copies `replace_variables()` in `mail.php`, so preview and send agree. Not changed here.

Related: docs/memory/designer/campaign-email-body-mail-pass.md, docs/memory/workflow/bug-hunt.md
