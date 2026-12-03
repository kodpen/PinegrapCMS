---
name: bound-href-scheme
description: A form field bound to a link's, form's, picture's or player's address never prints a javascript:, vbscript: or data: address, but an img src keeps an inline image
module: widgets
---

## What happens to a field value that starts a link's address?

`pg_sw_apply_tokens()` checks a form field filled at the start of an
`href`, `action`, `formaction`, `src` or `poster` value
(`pg_sw_token_starts_address()`; `src` and `poster` since the bound player,
[[bound-media-src]]).
When the value opens with `javascript:`, `vbscript:`, `livescript:` or
`data:` (`pg_sw_address_runs_script()`: entities decoded once, control
characters and spaces dropped, any case) the address becomes `#`; the
link's text still shows the value. Web, mail, phone and relative addresses
print as before.

## Can a picture's src hold an inline image?

Yes: the `src` of an `img` tag keeps a `data:image/png`, `jpeg`, `gif`,
`webp`, `avif` or `svg+xml` value (`pg_sw_address_is_inline_image()`,
`pg_sw_token_starts_img_src()`); an img never runs what it shows. The rule
blanked every inline SVG icon of the kodpen.com tools list (/araclar, its
form field `ikon`) once the bound player brought `src` into it. A link, a
form, a frame, `data-src` and a player's `src` or `poster` still print `#`.

## Why there and not in the template?

Any designer link bound to a text field (`_bindings.href`) printed what a
visitor typed: the Marketplace seller application's website
(`<input type=url>`, stored as a text box, no server check) was a link the
staff clicked, so `javascript:` ran in the site's origin with their
session (#7516). One check in the fill covers every widget and template.

## What is left alone?

`$extra` values (ids, detail URLs, widget state) are the renderer's own and
are not checked; a token after a fixed start (`href="/x/^^id^^"`) cannot
pick the scheme.
