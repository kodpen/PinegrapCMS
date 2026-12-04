---
name: link-resolve-router-forms
description: Address forms the link resolver answers as the router does (#13373): other URI schemes, old /pages/ addresses, a short link stored form, the bare panel directory; what it does not model
module: link_resolve
---

## Which hrefs are external with the class `scheme`?
- Any scheme but http and https that is not one of the named ones (mailto, tel, sms, javascript, data, ftp): `whatsapp:`, `skype:`, `geo:`, `callto:`, `about:`, `file:`. Before #13373 such an href was read as a site name and answered `unknown`, a broken link in the SEO report.
- A scheme with another host (`viber://chat`) stays class `host`, as before.
- The Prototype view's browser side marks `scheme` as external; the prototype viewer's server side lists the classes it knows and still draws it broken (bug #13376).

## What does the resolver do with an old /pages/ or /files/ address?
- `pg_link_old_address_name()` cuts every leading `pages/` or `files/` (any letter case), as `router.php` sends such an address to the name after it for good. `/pages/about` is the page, `/pages/` the home page. `pg_link_lookup_names()` cuts it too, so the prototype maps load the name.

## How is a short link found by an old address?
- After the exact name misses, the name is looked up in a short link's stored form (`pg_link_short_link_stored_name()`, the rule of `pg_short_link_path_name()`: `_` for a space, one slash between parts, none at either end), before pages, as the router does. `/blog/post/` and `/Old%20Page` reach the short links `blog/post` and `Old_Page`.

## Is the bare control panel directory the backend?
- Yes: `/pinegrap` (no slash) is class `backend`; the web server opens it as the directory. `/pinegrapx` is still a site name.

## What does the resolver still not model?
- A language directory (`/en/about`): the prototype viewer splits it itself; the SEO pass does not (bug #13374).
- Router names with no page or file behind them: `mcp.php`, `.well-known/...`, `llms.txt`, the site icon names, `@handle`, a token short link (43 characters), a pattern short link (`*`). They answer `unknown`.
- Recycled short links are in the maps, so a link to one counts as reaching it though the router answers 404.
