---
name: content-translation-mail-links
description: E-mail links in translated texts: the page's protected mail link (script and noscript) is opened for the language pass and protected again after it, the translator's own address too
module: translate
---

## Why was a paragraph with an e-mail link never drawn translated?
- `get_page_content.php` replaces each `mailto:` link with a `<script>` that calls `software.output_email_link()` and a `<noscript>` sentence before `pg_tr_finalize()` runs. The paragraph on the page was then no longer the stored one, so its translation was not found, while the Translations screen counted it as translated (#19691).

## What holds now?
- `includes/translate/mail_links.php`, used by `pg_tr_render_finalize()` through `pg_tr_mail_links_pass()`: the protected links are opened (`pg_tr_mail_links_open()`), the texts and the Design Canvas pictures are drawn in the language, and every mail link is protected again (`pg_tr_mail_links_close()`) before the page goes on. The page cache keeps the finished page, so no copy holds a plain address.
- A translation's own address (sales@ for the German page) is protected as well, also where the source text has no mail link.
- A page whose mail links stand plain (protection off, or the page editor) stays as it is; so does a link printed after the protection ran.
- When the last step fails, the page goes out with its texts untranslated rather than with a plain address.
- The noscript sentence is `lang()` text in the page's language; a language with no language file reads it in English ([[software-text-in-site-languages]]).

## What to watch?
- A pass that rewrites part of a stored text before `pg_tr_finalize()` hides that text from the lookup: open it for the language pass, or do it after.
- The protection's two halves are the pattern in `get_page_content.php` and the one in `mail_links.php`: change both. The opening half also reads the script with the id it carried before (`valid-page-html.md`).

## Where is it tested?
`tests/translate_mail_link_test.php`.
