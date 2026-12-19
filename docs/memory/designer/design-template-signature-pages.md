---
name: design-template-signature-pages
description: A design template's signature_pages key: the sector's own pages, where they are taken from, what never goes in them, what reads them
---

## What reads them?
- `'signature_pages'` in the template file, right after `'pages'`: page keys. `pg_design_template_likeness_pages()` puts home first and the named pages after it; the likeness test compares them ([[design-template-likeness]]). `test_design_template_likeness_signature_pages_exist` fails on a key the template has no page for.
- Naming the pages changes no page, so no template's version was raised for it.

## Which pages are they?
- Architect (2026-12-19, agent channel message 4478): the sector's own pages, taken from the template's `designer/design-template-<name>*.md` (the pages its polishing step rebuilt, else the sector pages it lists): a launch's features and compare, a resort's slopes, a ferry's routes. Home is not named; the reader puts it first.
- Never in it: the standard pages (about, contact, faq, privacy, blog, newsletter, search, inbox, legal), account and staff pages, a request, enquiry, booking or application form with its views and lists, e-mail pages, the shop's own pages (shop, product, cart, checkout, order) and the calendar pages. A sector page that needs the shop (Boutique's lookbook and gift guide) may be named.
- A new template names its signature pages from its brief ([[design-template-brief]]).

Related: docs/memory/designer/design-template-likeness.md, docs/memory/designer/design-templates-file-format.md, docs/memory/designer/design-template-brief.md
