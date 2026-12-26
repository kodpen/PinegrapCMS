---
name: decisions-made-schema-119
description: Decisions made, schema part 119 (2026-12-25, owner polls 527, 530; architect): table email_confirmations, column orders.key_code, form_fields.contact_field from ENUM to plain text
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-118.md`.

## Where does a sign-up or an address change wait for its link? (owner, 2026-12-25, agent channel poll 527, message 8309)
- Asked for steps AE2 and AE4 of `plans/account-existence-setting.md` with two choices: one new table; everything sealed inside the link. Owner: "Evet, tek yeni tablo".
- Table `email_confirmations`: a request waits 24 hours at most. The column that tells a sign-up from an address change is plain text, no ENUM. No password is kept in it: the password is chosen on the link's page and the send spends the token.
- `membership_activations` stays as it is. One set of functions reads the table for every door.

## Which column remembers an order's one-use code? (owner, 2026-12-25, agent channel poll 530, message 8432)
- `orders.key_code` VARCHAR(50) NOT NULL DEFAULT '', named in the poll. Written when an order is completed with a key code, whatever the code's Report setting; empty on older orders. What it is for: `decisions-made-product-378.md`.

## May form_fields.contact_field stop being an ENUM? (architect, 2026-12-25, under the owner's rule of poll 468)
- Yes: VARCHAR(32), its NULL rule and default kept, the table's charset. It needed a new value (`opt_in_sms`), every write passes one list (`pg_cf_contact_fields()`), nothing reads the type's order or number and no key breaks: the rule of `decisions-made-schema-95.md`.
- A value outside the list is refused in words. Rows bound to `opt_in_sms` are repaired from the published tree by the save's own function; no tick is made for the past. It is a PR of its own.

Related: docs/memory/plans/account-existence-setting.md, docs/memory/workflow/decisions-made-product-378.md, docs/memory/workflow/decisions-made-schema-95.md
