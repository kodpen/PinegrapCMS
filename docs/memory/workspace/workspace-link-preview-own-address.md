---
name: workspace-link-preview-own-address
description: Which addresses of the site's own get no link preview card in a Workspace message (panel screen, file, unknown name), how the site's hosts are told, cards kept from before (#22262)
module: link_resolve
---

## Why did a panel link get a "Sign In" card?
- The job read it without a session, as another site's address, and kept the sign-in page's title (#22262). Each such read also took one of the hour's 60.

## Which addresses of the site's own get no card?
- Every address on the site's own host that leads to no page of it: a panel screen, a file, a name nothing answers, an address outside the site's folder.
- `ws_link_preview_wanted()` is false: no row, no read, no place in the hour's count. A row already waiting for one closes as `none` with no `read_at`.
- A redirect from another site to such an address gives nothing.

## How is it decided?
- `ws_link_preview_own_places()` asks the link resolver (`pg_link_maps_for_items()`, a few small reads, none for another site's address) and answers `page`, `read` or `none`; an address it leaves out is another site's.
- `page`: one name, the card from the page's data, no call.
- `read`: a product, a record or a language's address below a page every visitor opens, or a short link of more than one part; read by a call as before.
- An address below a page that is not public is `none`: the call met the sign-in page there too.

## Which hosts are the site's own?
- `pg_link_own_hosts()` (`fn/link_resolve.php`; the File Manager's "Where used" reads the same list): `HOSTNAME_SETTING` and the request's `HOSTNAME`, with or without `www.`, http or https, any port.
- No setting names a further alias: a link to one, sent from the main address, is read as another site's.

## What of the cards kept from before?
- `ws_link_preview_card_rows_map()` leaves them out for the screen and the API; the rows stay. A card of one page name is kept without a lookup.

Tests: `tests/workspace_link_preview_test.php`.

Related: docs/memory/workspace/workspace-link-preview-read.md, docs/memory/platform/link-resolve-router-forms.md
