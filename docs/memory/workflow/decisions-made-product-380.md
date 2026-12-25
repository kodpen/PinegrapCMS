---
name: decisions-made-product-380
description: Decisions made, product part 380 (2026-12-25, architect), rules only: products of a private page, an agent request's place, Log in as User, a changed address, the sign-up link's page
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-379.md`.
- All of this part is the architect's and is written as rules only (`workflow/access-findings-off-github.md`).

## Who sees a product that only a private page lists? (architect, 2026-12-25)
- What only a private page lists (a group, a product, a set) opens for those who may open that page: on a listing, the product view, the classic pages, the cart, the wish list, recommendations, a short link and the storefront API. What no page lists is open.
- Guest and registration folders count as open to everyone, as the search reads them. A private page that shows the whole catalog closes what no open page lists.
- One function answers it, and its answer is renewed at every save in the same request.
- A page put away keeps what it kept: while the only listing page is in Drafts or the Recycle Bin its products stay closed. They open when the page is erased, made open, or the group or product is taken off it. An open page put away closes nothing.
- Edit Product and the product group's form name the page that keeps a product closed, with a link, to who may see that page.

## With whose access is the place of an agent request read? (architect, 2026-12-25)
- What a request shows of the place it was asked in (a note, a Data table, a page, a canvas, a task, a file, a channel) is read with the asker's access at the moment of reading, and with the reader's when a person reads it. Without access neither the text nor the asking line is given, and the request ends with the locked note's neutral reason.

## When does a Log in as User session end? (architect, 2026-12-25)
- When the operator's own sign-in ends: it is bound to the operator's sign-in row, never to a value that renews by itself. A session without the binding ends at once.

## What follows an account's change of address? (architect, 2026-12-25)
- One function (`pg_account_address_changed()`): one notice to the proven old address, whoever made the change; the member's other sessions end, all of them on a staff change.
- A support conversation tied to the account follows the proven new address, only where its address was the old one, with a line in the thread. My Account lists conversations by the tie.

## What does the page of a sign-up link show? (architect, 2026-12-25, step AE2)
- The request's first name, last name, the username when the form asked for one, and the marketing questions with the answers given, each in the form's own words; all can be corrected before the button. A yes to SMS or a call stands with its number, which can be corrected or emptied; an emptied number takes the yes with it.
- What stands at the button counts: a yes left is pending from the tick's day and granted on the link's day; one taken away is a no of the link's day; one ticked there is a yes of the link's day, with the page as its source.
- Other mapped contact fields are not shown and are left out when a name or the number changes. The e-mail greets no name. The storefront API's sign-up ends on the same page. The audit line says that values were changed, never the values.
- A yes to e-mail standing at the button lifts a bounce or complaint block as `pg_fs_confirm()` does; a plain sign-up lifts none. The personal data notice's consent box is shown as a question: taken away, no row is written and no refusal row.

Related: docs/memory/workflow/access-findings-off-github.md, docs/memory/plans/account-existence-setting.md, docs/memory/workflow/decisions-made-product-381.md
