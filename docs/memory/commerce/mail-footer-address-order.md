---
name: mail-footer-address-order
description: The organization's name and address in the footers of campaigns and commercial mails follow the order of its country; how a renamed company finds a footer stored in either order
module: mail, email_designs, company_renamed, organization_address
---

## In which order does a mail's footer write the organization's address?
- In the order of the organization's country (Site Settings > General > Organization), the name first in every country: "Régi Kft, Budapest, Váci utca 1, 1051, Hungary". `pg_organization_address_footer_lines()` gives the lines, or null where the footer keeps the text it always had: every country whose order is the software's own, and the United States (`address-in-country-order.md`).
- Plain text (campaign, its job, the test send, a flow's mail): `pg_mail_organization_line()`, joined by a space. The fixed HTML footer: `pg_mail_organization_html()`, a part on each line of the source. The address element of an e-mail design: `pg_mail_footer_address()`, joined by a comma.
- The country is printed as it was typed in the settings; alone it is no address (`seller-address-typed.md`).

## How is a stored footer found when the company changes its details?
- A campaign keeps the footer in its body. `pg_company_renamed_body()` replaces a line only when it is exactly the old one, so it compares with both writings: the country's order, and the software's own, which every footer had before (`pg_mail_footer_address($org, false)`). The new line is written in the country's order.
- A third writing would have to be added there too, or waiting campaigns go out with the old name.

Tests: `tests/mail_footer_address_order_test.php`, `tests/company_renamed_test.php`.

Related: docs/memory/platform/company-name-applied-told.md, docs/memory/commerce/address-in-country-order.md
