---
name: design-template-bookshop-theme
description: Bookshop template 1.4.1 theme pass: corners left to the look, the fourth category tile, sample portraits and the new-account note made to follow the palette; what keeps a fixed colour
---

## What was fixed? (1.4.1, bookshop-1, PR #14190)
- Every `rounded-pill` is gone (badges, the shop's category chips, the AI summary buttons, the book club's step numbers, the comment badges): it made a pill under Corporate and Paper alike. The look now gives the corner.
- The home's Cards & Gifts tile was `bg-success-subtle`, a fixed green under every palette. It is now `bg-body border`, the page outlined. `bg-body-secondary` was tried: its small primary "Browse" link measured 3.9 to 4.3:1 in dark mode, and the template's tinted-text rules cover only `bg-body-tertiary` and `bg-primary-subtle`.
- The about page's team portraits and the login region's sample portrait were Forest's green `3f6212/ffffff`; now the neutral `f1f5f9/334155`.
- The conversation page's "We opened an account for you" note was `alert-info` (a fixed cyan), now `alert-secondary`.

## What keeps a fixed colour, and why?
- The comment stars keep `text-warning` with the rating in words; the sent notice keeps `alert-success` and a held comment `text-danger-emphasis`: they say a status. The footer is a dark band by `data-bs-theme="dark"` on `bg-body text-body` ([[design-template-theme-colours]]). The e-mails keep their inline colours: a mail client reads no theme.

## What was opened?
- Sandbox, `design_preview.php?template=<id>&page=<key>&look=<look>&palette=<palette>&still=1`, dark by `data-bs-theme` on `<html>`, transitions off, reduced motion: home, events, book_club, about, contact, newsletter, blog, search in pine, ink-sand, forest × corporate, paper × light, dark at 1440 and 390 px (192 loads), scanned with `pg_contrast.js`. After the fix: no text under its minimum, no sideways scroll, no PHP message, no script error.
- The home was drawn with the family's three blocks put in after the hero (a throwaway copy of the template, not committed).
- The preview answers 404 for shop, product, cart, checkout, order, blog_post, the account, inbox, conversation, staff and error pages.
- Measuring right after switching `data-bs-theme` reads colours mid-transition (1.07:1 seen); turn transitions off first.

## Which tests cover it?
- `test_bookshop_follows_the_theme` in `tests/design_template_bookshop_test.php`.

Related: docs/memory/designer/designer-blocks-bookshop.md, docs/memory/designer/design-template-bookshop.md
