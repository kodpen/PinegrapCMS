---
name: company-name-applied-told
description: Who is told where the old company name or address still stands when an applied Workspace proposal, the Site API or an assistant changed it, and which firm name a certificate printed again carries.
module: company_renamed
---

## Who is told where the old name or address still stands after a proposal is applied?

- Everybody who reads the channel: the decision message of the applied change ends with the lines the General screen shows after a save (which stored texts followed, which settings and places still say the old one).
- The program that applied it: `POST /workspace/changes/{id}/apply` returns the same lines, plain text in the site's language.
- `pg_settings_fields_write()` hands on what `pg_company_renamed()` returns. It used to drop it, so the old name stayed in a footer or a contract and nobody was told.
- The proposal's fields hold the organization's name and address only: the tax number and the e-mail address are changed on the General screen, which has its own notice.

## Which firm name does a certificate printed again carry?

- The name in force when the course was completed, read from `company_history` (`company-renamed-hunt.md`), not today's. A certificate of March printed in June used to name a firm that did not exist in March.
- A day before the history begins, or a site with no history, prints today's name: the older one is not known.
- The logo and the signature stay today's: only texts are kept in the history. This is known and no fault.
