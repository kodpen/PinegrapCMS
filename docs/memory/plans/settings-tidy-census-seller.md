---
name: settings-tidy-census-seller
description: Settings census, second round: the seller identity in General › Organization and in Ecommerce › Product feeds, who reads each, when the two names differ, and the ways to join them
---

## How was this read?
- On development 9b7d8c09c, the code and the cards on a sandbox (2026-12-25). Paths under `pinegrap/`. Which value wins is the architect's to decide; the plan that takes a line deletes it.

## Seller identity: where is it, and who reads it?
- General › Organization, "Organization Name" and the address: `config.organization_*`, read as `ORGANIZATION_*` by over 100 files (mails, papers, invoices, shipping): `ui/settings-ecommerce-programmes-feeds.md`.
- Ecommerce › Product feeds, group "Seller" (Seller name, Seller website, Privacy policy address, Terms of sale address): JSON in `config.product_feeds`. Readers, all in `includes/fn/product_feeds.php`: `pg_product_feed_openai_row()` (all four), `pg_product_feed_xml_head()` (name, website). The Google TSV feed and Merchant Center's push send none of them.
- Beside them: Accounting's "Address the sale was made at" (`erp_web_address`: invoices, waybills, legal documents). Visitors and privacy holds the cookie policy's address and the KVKK notice page, other papers; a terms page is chosen on each checkout page.

## Can the two names differ on a running site?
- Yes. Any Ecommerce save stores the name the box shows. A rename in Organization carries it over only while both are equal (`pg_company_renamed_stored()`). Tried: "Acme Store" in the feed stayed through a rename to "Beta Ltd". Then shoppers in the OpenAI feed see one seller, and mails and invoices name another.
- Emptied: the box shows the organization's name again, but the stored name is empty. The OpenAI build fails with "needs the seller name", and the XML title is "Products".

## Ways to join the seller
- A (recommended): an empty Seller name means the organization's name, an empty Seller website the site's address (the XML feed does this already); the box stays empty and shows that value as its placeholder. A name typed differently stays. Running sites: a stored name keeps its feed as it is; an emptied one starts to build, and OpenAI rows gain `seller_url`. No schema step.
- B: the feed always takes Organization's, the two boxes go. A shop that sells under another name changes its name in the feed.
- C: as today. The privacy and terms addresses stay in Product feeds in all three: they are asked nowhere else.

Related: docs/memory/plans/settings-tidy-census.md, docs/memory/ui/settings-ecommerce-programmes-feeds.md, docs/memory/platform/company-renamed-hunt.md
