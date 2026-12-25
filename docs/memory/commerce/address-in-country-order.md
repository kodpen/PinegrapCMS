---
name: address-in-country-order
description: An address and a full name in the order of their country (2000 Sydney NSW, a Japanese order small to large before): the shipped data, the two functions, who asks them, what is left
module: address_order
---

## In which order is an address written?
- In the order of its own country (#20062). Every writer asks `pg_address_rows($address, $writing)`, `pg_address_lines()` or `pg_address_html()` (`includes/fn/address_order.php`) and keeps no order of its own.
- `$writing` names today's way of a country whose order is the software's own (`pg_address_own_writing()`: document, plain, receipt, slip, panel, parts, print, recipient, line, contact). Such a country prints to the letter as before; a country of the list ignores it.
- The country's name is the last line, also in Japan. The state prints as given, code or name; a Latin address gets the Latin name of one in the country's letters (`platform/install-region-states-data.md`). A missing field leaves no line, comma or space. A layout with the name in a cell of its own passes `name` as '' and keeps it there.
- Untouched, by field: carriers, marketplaces, e-documents, exports, the API's fields, the boxes of the forms.

## Where does the list come from?
- `includes/geo/address_order.php`, written by `tools/build_address_order.php` from libaddressinput (CC-BY 4.0) and CLDR (Unicode-3.0); attribution, versions and day in its head (the package has no list of third-party data). Never by hand.
- A country is in it when the source's order of N O A Z D C S differs from ours. The company above the person is no difference: the 22 countries that differ in that alone (FR, NL, AT, BE, CH, SE, FI ...) print as before, on purpose (architect, 2026-12-24). A country listed for another reason takes its whole format, the company's line too (Australia, Brazil).
- The tool drops letters between the fields ("CH-", "JERSEY"), reads S as the town where the source labels it so (Romania, Latvia) and sets a field the source does not name beside its neighbour (Japan's town between street and state).
- China, Hong Kong, Japan, both Koreas, Macao, Taiwan and Thailand have a second format for their own letters; one such letter in the address picks it.

## Which name comes first?
- `pg_person_name($first, $last, $country, $salutation, $suffix)`; no country: the site's.
- As CLDR: Han, Kana, Hangul, Khmer, Sinhala, Tamil, Telugu letters put the family name first in every country; in shared letters only HU, VN (Latin) and MN (Cyrillic). "Taro Yamada" in Latin letters keeps the given name first.

## What did the architect decide?
Architect (2026-12-24): no short list typed by hand; a tool builds it once from Google's address data (local format for local letters, else the Latin one) and CLDR's names, for every country whose order there differs from today's. A country whose order is today's keeps today's writing, separators too. A name without an address takes its own country's order, else the site's. One function for each; the shop's address follows the shop's country.

## What is left?
- The ERP's papers (`erp_seller_locality()`, waybills, `document.php`, `reconciliation.php`), `erp/accounts.php`, `order_flow.php`.
- Campaign footers: `pg_mail_organization_line()`, `pg_mail_commercial_content_html()`, `pg_mail_footer_address()`, `send_email_campaign.php`. `pg_company_renamed_body()` finds the stored line by its exact text, so it must know both writings.
- Layout templates a site copies (`includes/templates/` order_receipt, view_order, order_preview, shipping_method, my_account): `layout_convert.php` reads them token by token.
- Names joined in SQL (`pick_waves.php`, `submitted_form_list.php`, `panel/search.php`, `pg_sw_submitter_name_sql()`), volunteers, privacy export, the verified address script.

## Where is it tested?
- `tests/address_order_test.php`: every kept country against today's text, each listed one with fields missing, names, the tool.

Related: docs/memory/commerce/order-documents-address.md, docs/memory/commerce/seller-address-typed.md
