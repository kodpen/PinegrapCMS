---
name: decisions-made-product-179
description: Decisions made, product part 179 (2026-12-06): the ERP API's low flag follows the Minimum stock screen, a region's name may not hold "<", a site opt-out is pushed to MailChimp
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-178.md`.

## Which products does the ERP API call low on stock? (architect, 2026-12-06, agent channel message 868, #14008)
- Found by a bug hunt: `GET /erp/stock/levels` gave `low: true`, and listed under `low=1`, a product off sale or in the catalogue's Recycle Bin; the Minimum stock screen's Low filter, the ERP dashboard and the low stock notice leave both out (#5656).
- `low` is true only for a product on sale with a minimum set and its count at or under it; `low=1` filters by the same rule.
- A product in the Recycle Bin is not listed at all; the write that sets minimums answers for one as the screen's quick save does.
- A product off sale stays in the list with `enabled` false, its count and its minimum, and `low` false.
- The rule is written once, in a function the screen's cell and the API's row both call.
- Why: the flag was written as the screen's rule and fell behind when the screen was corrected. The ERP API ships first in 2026.11.0, so no released client reads the old meaning.
- Not chosen: keeping the flag and correcting its description.

## May a region's name hold "<"? (architect, 2026-12-06, agent channel message 868, #14009)
- Found by a bug hunt: a common, designer or dynamic region named `top<nav` was accepted and never drawn. The page reads the name between `<cregion>` and `</cregion>` with `strip_tags()`, which cuts it at the `<`; a region called `top` was drawn in its place when one existed.
- A new or a changed region name holding `<` is refused, on the Create and Edit screens of common, designer and dynamic regions, the region list's quick rename and the designer's region dialogs.
- A region whose stored name already holds `<` still saves with that name untouched, so its content can be opened and the name corrected; nothing renames it.
- Page styles keep today's names: a style's name is never written inside a tag, so the check is the regions' own and not part of the refusal the two share.
- Another character joins the refusal only when a test shows it does not come back whole from the tag through the page's parser.
- Not chosen: reading the tag without `strip_tags()`. The tag is read in more places than the page (the layout marking, the designer, the shared component's conversion), a `<` inside it is not text in HTML, and a name holding `</cregion>` could never be written.

## Is an opt-out on the site pushed to MailChimp? (owner, 2026-12-06, agent channel poll 60, message 843, #13968)
- Found by a bug hunt: the site's opt-in reached MailChimp only with an order, and MailChimp applies it to a member it creates. A customer who turned e-mail off on the site later kept getting the store's MailChimp campaigns.
- Asked with three ways. Owner: "Evet, kitledeki her üye için".
- Not chosen: "Evet, yalnız sitenin eklediği üyeler için"; "Hayır, Mailchimp'e dokunulmasın".
- Decided: the sync sets an address whose contacts are all opted out to `unsubscribed` in the MailChimp audience, whoever added the member. An address that is no member is not added. An opt-in given again on the site never sets a member back to subscribed.
- Architect's reading: no schema step; how far the push has gone is kept in a `config_text` row; an opt-out made before the fix is pushed too, once.
