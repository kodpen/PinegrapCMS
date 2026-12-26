---
name: decisions-made-schema-117
description: Decisions made, schema part 117 (2026-12-25, owner polls 520, 521): a site may hide whether an address has an account; a product's maximum quantity may count the customer's earlier orders
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-116.md`.

## May a site be set never to say whether an address has an account? (owner, 2026-12-25, agent channel poll 520, message 8180)
- Before and, with the setting off, after: "Forgot password" answers every address alike; the sign-up, the affiliate sign-up, a form's and the checkout's account opening and an address change do not.
- Asked with three choices: a site setting that starts off; the same on every site without a setting; as today. Owner: "Site ayarı olsun, kapalı başlasın".
- Kept as the `config_text` row `account_existence_hidden` ('1' is on, no row is off), with no schema step: `config` takes no new column. One switch on Site Settings › Accounts and sign-in. A running site does not change.
- What every door answers while it is on, and the steps: `plans/account-existence-setting.md`.
- It is written everywhere as the setting and what it does.

## Does a product's maximum quantity count the customer's earlier orders? (owner, 2026-12-25, poll 521, message 8182)
- Before: `products.maximum_quantity` held inside one order, so two orders took twice a concert's seats for one family, or two of a product sold one to a customer.
- Asked with three choices: a scope and a period; the scope alone, for all time; as today. Owner: "Evet, süresiyle birlikte".
- `products.maximum_quantity_scope` TINYINT UNSIGNED NOT NULL DEFAULT 0 (0 this order, as today; 1 the customer's orders too) and `products.maximum_quantity_days` SMALLINT UNSIGNED NOT NULL DEFAULT 0 (0 all time, else the last N days).
- The same customer is the one condition of `commerce/offer-same-customer.md`; no second copy of it is written.
- Every placed order that is not cancelled counts, a pending one included; a cancelled line or a returned piece gives its share back. Days are counted from the order's date.
- A dated ticket counts each date by itself (`order_items.calendar_event_id` with `recurrence_number`).
- One pure function says how many the customer may still take and whether the number may be told; every screen follows it, and the check runs again at submit once the address is known.
- Architect: the number is told, and the cart's line lowered, only for a signed-in account whose address is proven. A guest and an unproven account read the shop's own rule; nothing is lowered for them and the refusal at submit says the same sentence whatever the count. Staff and the API's caller with a key get the number.
- A set counts as its own product, its parts not against the parts' limits. A subscription's renewal counts as an earlier order and is never refused itself.
- An offer's gift line and a line staff add stay outside it; Create Order shows the sentence as a warning and staff may go over it. The API's and the storefront's order routes refuse over it with a code of their own.
- Each product row has its own limit, a variant too; one limit over a whole variant set is not part of it.
- A guest who writes another address is not found; no shop software finds that.

Related: docs/memory/plans/account-existence-setting.md, docs/memory/commerce/offer-same-customer.md
