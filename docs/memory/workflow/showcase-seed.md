---
name: showcase-seed
description: tools/showcase/seed.php fills a development site with English sample data for README and promotion pictures: sections, the state file, what it changes in settings, the traps met while writing it
---

## What is the showcase seed?

- `php tools/showcase/seed.php --pinegrap=<dir> [--only=a,b] [--list]` fills a development site with sample content for README and promotion pictures: a team that sells around the world, a catalogue not tied to one trade, fourteen months of orders and visits, and a Workspace.
- It refuses a hostname that is not a development one (localhost, 127.0.0.1, `*.test`, `*.local`, `dev.*`) unless `PG_SHOWCASE_SEED_ANY_SITE=1` is set.
- Sections, in order: `settings`, `team`, `catalogue`, `orders`, `visitors`, `site`, `workspace`, `worktools`, `erp`, `fresh`.
- `erp` opens three tills (bank, cash, card terminal), invoices the complete seeded orders of the last six weeks with `erp_invoice_from_order()`, pays most of them with `erp_post_receipt()`, writes sixteen expenses with `erp_expense_save()` and moves the card takings to the bank; nothing is inserted into the ledgers directly.

## What does a second run do?

- Each section runs once; what it wrote is kept in `pinegrap/data/showcase_seed.json` and a second run skips it.
- `fresh` runs every time: it adds the last hours' orders, visits and panel activity, so it is run right before the pictures are taken.
- After `settings` the runner starts itself again, so the later sections run with the English panel language.

## What does it change in the site's settings?

- Panel language to English, base currency to US Dollar, direct messages switched on (`config.chat_enabled = 1`); the values before are kept in the state file (`language_before`, `base_currency_before`, `chat_before`).
- Five team accounts with random passwords nobody is told; pictures are taken as the administrator already signed in.
- Four flows are published from the starter templates and run on their own times; none of them sends e-mail.
- The dashboard's goals are not seeded: they are saved from the panel (`dashboard_personal_save`, part `goals`).

## Which traps did writing it meet?

- A product's `name` is its stock code and `short_description` the title a list shows; `order_items.product_name` holds the code.
- The dashboard's out-of-stock list reads `products.out_of_stock = 1` with `out_of_stock_timestamp`, not a zero quantity.
- A comment waiting for approval has no publish date; with one, the scheduled job publishes it.
- A channel shows its messages in id order, so a message dated earlier than the one before it breaks the day separators: the seed writes them in time order and backdates afterwards.
- An approval is answered with `approve` or `reject`.
- A flow from a template needs the template's graph saved first (`ws_flow_save`), then `ws_flow_template_setup` with the answers and `publish`; without the graph it stays a draft with no starting box.
- The dashboard greets by the site's time zone: pictures taken at night say "Good night".

## How does it relate to the other seeds?

- `tools/screenshots/seed.php` fills a sandbox for a step's own screen check (`ui/panel-screenshots.md`); the README pictures follow `readme-screenshots.md`.
