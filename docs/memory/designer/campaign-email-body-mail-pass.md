---
name: campaign-email-body-mail-pass
description: The mail pass for designed campaign bodies and the outgoing mode of mail_html.php for pasted HTML (MA5a #9413): what each keeps, takes out and reports
module: mail_pass, mail_html
---

## What does the mail pass do?
- `pg_mail_pass($html)` (`includes/fn/mail_pass.php`, pure) runs on the e-mail render of an e-mail design before the body is stored. It takes out scripts, every `<style>` (the page CSS), every `<link>` and every plain comment (Outlook's conditional comments `<!--[if …]>`, `<!-->`, `<!--<![endif]-->` stay): mail programs drop linked sheets and most read no class rules, so a design carries its look inline.
- Every `var(--x, fallback)` in a style or presentation attribute of a tag (`style`, `fill`, `bgcolor` …; `pg_mail_pass_tag_vars()`) becomes its fallback, the innermost first; a `var()` without one stays. No mail program knows the page's custom properties. Text between tags (a sentence or a code sample reading `var(--x, y)`) and attributes that hold a link or words (`href`, `src`, `alt`, `title`, `value`, `data-*`, `aria-*` …) are left as written (bug hunts 2026-12-05 and 2026-12-09).
- `pg_mail_pass($html, $vars)`: a name given in `$vars` (the design's palette, `email-designs.md`) is written as that value instead, with or without a fallback; only a hex or a plain `rgb()`/`rgba()` value is written (`pg_mail_pass_value_ok()`), anything else keeps the fallback (MA5d2 #9542).
- One head style goes in (`pg_mail_pass_head_style()`, placed by `pg_mail_pass_put_head_style()`: end of the head, start of a head without its end tag, a new head before `<body>` or after `<html>`, else the fragment becomes a document): under 620 px `.pg-mail-frame` takes the width, `.pg-mail-col` stacks, `.pg-mail-wide-only` hides. A program that drops it still shows the inline look.
- Blank lines are folded, but not inside `<pre>` or `<textarea>`, where a line break is content.
- It answers `html`, `has_footer` (a tag carries the attribute `data-pg-mail-footer`; the words in text or in another attribute's value, or a footer commented out, do not count, or the campaign's unsubscribe footer would go: the fixed campaign footer is then left out), `bytes` and `clipped` (over 102 KB, where Gmail cuts a mail, `pg_mail_pass_clip_bytes()`).
- It writes no tables: the mail blocks' frame and columns are presentation tables already (`email-designs.md`). It runs only on an e-mail design's body (`pg_email_campaign_design_body()`).

## What does the outgoing mode keep?
- `pg_mail_html_clean_outgoing($html)` cleans HTML pasted as a campaign's body with the incoming lists (`pg_mail_html_elements()`): no scripts, forms, frames, event attributes, `javascript:` links, `@import` or `@font-face`.
- Unlike incoming it answers a whole document (viewport meta, the sheet with its `@media` rules in the head, the body's look on `<body>`), keeps an https picture's `src` in place and https `url()` in styles, and keeps a link that is one merge field (`^^name^^`) and a link or picture by its path on the site (`/shop`, `pg_mail_html_site_path()`), which `pg_email_campaign_prepare_html_body()` makes whole.
- Plain http pictures, Content-ID pictures and `data:` urls in CSS are left out. Over `pg_mail_html_max_bytes()` (1 MB) before or after, or nothing to read left: ''.
- The incoming mode is unchanged: both share `pg_mail_html_read()`, the mode passed down to the CSS, link and picture checks.

Tests: `tests/mail_pass_test.php`, `tests/mail_html_outgoing_test.php`.

Related: docs/memory/designer/campaign-email-body-way.md
