---
name: decisions-made-schema-97
description: Decisions made, schema part 97 (2026-12-24): six approvals for columns and an index of 2026.11.0 (polls 434, 438, 439, 453, 456, 466), added before their readers
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. `order_items.access_from` (poll 459) is recorded by PR #19589 in part 93.
- The columns and the index are built by PR #19636, before the code that reads them: `release/columns-ahead-of-their-readers.md`. Lines marked "Architect" are the architect's settlement, not the owner's word.

## May the open version keep the account's name and tax number on cash rows and cheques? (owner, 2026-12-24, agent channel poll 434)
- Owner (2026-12-24): "Dört sütun eklensin".
- Built: `account_title` VARCHAR(255) and `account_tax_number` VARCHAR(32), both NOT NULL DEFAULT '', no index, on `erp_cash_transactions` and `erp_cheques`.
- Architect: the columns come empty; the job that writes and reads them fills the older rows once.

## May the open version add a switch that keeps a currency's rate? (owner, 2026-12-24, agent channel poll 438)
- Owner (2026-12-24): "\"Kurumu koru\" anahtarı olsun".
- Built: `currencies.keep_rate` TINYINT(3) UNSIGNED NOT NULL DEFAULT 0 after `base`, off for every existing currency.
- Architect: while it is on, the automatic update leaves that rate alone, the list marks it as kept by hand, and the factor-of-two bound does not apply.

## May the open version add a limit of pre-orders to a product? (owner, 2026-12-24, agent channel poll 439)
- Owner (2026-12-24): "Ön sipariş sınırı eklensin".
- Built: `products.preorder_limit` INT UNSIGNED NULL, empty = no limit.
- Architect: what is sold is counted from the order lines that keep their pre-order date; nothing else is stored.

## May the open version add an index for a contact's orders? (owner, 2026-12-24, agent channel poll 453)
- Owner (2026-12-24): "Dizin eklensin".
- Built: one index, `idx_contact (contact_id)` on `orders`. With 50,000 orders a contact's list went from reading about 49,000 rows to at most 5; adding it took 0.1 s.

## May the open version add a language to an account? (owner, 2026-12-24, agent channel poll 456)
- Owner (2026-12-24): "Cari kartına dil alanı".
- Built: `erp_accounts.language` VARCHAR(16) NOT NULL DEFAULT '', a code as `site_languages.code` stores it, blank = the site's language.
- Architect: one reader, "the language of this account", serves every mail and PDF to an outsider; a removed language counts as blank; no default is tied to a country.

## May the open version add a setting that opens a product's access when the order is paid? (owner, 2026-12-24, agent channel poll 466)
- Owner (2026-12-24): "Ürün ayarı, yenide açık".
- What the poll said: a product that sells access gets "Open when the order is paid", off on every product there is, on for a product made new. While the order waits, the receipt, the mail and My Account say "Opens when your payment arrives"; marked paid, the access opens once and its days count from then.
- Built: `products.access_when_paid` TINYINT(3) UNSIGNED NOT NULL DEFAULT 0. 0 opens at the order as before, 1 waits until it is paid. Nothing is filled; the code that makes a product writes the "on", never the column's default.
- Architect: one opening function serves every way an order becomes paid; folder access, its days and membership days go through it.
- Architect: a part a gift card left short waits; an order with nothing to pay, or paid at once by card, opens at once; a payment taken back later leaves the access to the refund's rule.
- Architect: a duplicate keeps its source's value; the API and the import take the field and default to on.

Related: docs/memory/release/columns-ahead-of-their-readers.md, docs/memory/workflow/decisions-made-schema-89.md, docs/memory/workflow/decisions-made-schema-84.md
