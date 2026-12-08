---
name: claude-plugin-listing-pages
description: The Claude plugin's public pages (architect 2026-12-08): all on pinegrap.com, /claude for setup, /claude-privacy for the privacy policy, /contact for support; what the directory's form asks
---

## Where are the plugin's pages?
- Owner (2026-12-08): "paylaşılacak sayfaların kodpen.com da olması daha makülse … tercih sende". Architect (2026-12-08): all on pinegrap.com.
- Setup and use: `https://pinegrap.com/claude`, a documentation page, under API in the Docs menu.
- Privacy policy: `https://pinegrap.com/claude-privacy`, a page of its own, outside the Docs menu, linked from `/claude`.
- Support: `https://pinegrap.com/contact`, which is there today. Home page: `https://pinegrap.com/`.
- On 2026-12-08 `/claude` and `/claude-privacy` answer 404: neither is written.

## Why pinegrap.com and not kodpen.com?
- The plugin carries the product's name, and user documentation is only on pinegrap.com (`workflow/owner-rules.md`), so a reviewer and a user find the manifest's addresses on one site.
- pinegrap.com is English at its root; kodpen.com is Turkish at its root with English under `/en/`, so a page there is written twice.
- kodpen.com keeps a privacy page for Kodpen's Chrome extensions, which carry Kodpen's name. The plugin's policy names Kodpen as its publisher and links kodpen.com's privacy policy for sites Kodpen hosts.

## Who writes them, and when?
- A session on the owner's machine, as every pinegrap.com page (`workflow/user-docs-writing.md`), after CB3: `/claude` is written from the bundle's README and skills.
- Owner (2026-12-08) read the privacy policy's draft and approved it: "Evet, uygun". The approved text is `PRIVACY.md` in the plugin's repository, and the page is published from it.
- A change to what the policy claims is read by him again; a legal text is not published on a session's own word.
- A new documentation page adds its link to the Docs menu of every English page.

## What does the privacy policy say?
- The plugin is skills and the address of the person's own site; no program runs on their machine.
- Data goes between Claude and the person's site only; Kodpen runs no server between them, receives nothing and keeps nothing.
- The site's owner answers for the personal data on the site; the access is taken back on Application Access or in Claude.
- If a later version of the bundle sends anything elsewhere, the policy and the form's answers change first.

## What does the directory's form ask? (read 2026-12-08)
- Six steps: Source, Content, Listing, Data handling, Compliance, Review and submit. Content and Listing fill from the validated repository.
- Source checks: a README that says what the plugin does and which data it sends; a LICENSE file or a `license` field; an icon in `plugin.json`; a privacy policy address when it talks to a remote server; code that runs on the person's machine only from Verified organizations.
- Data handling: personal data (none, reads only, reads and stores; data pulled through connectors counts); data sent to a service other than the declared connectors; how long the service keeps what it gets from Claude; whether it is meant for people under 18.
- Compliance: a contact e-mail and four confirmations in the organization's name. Review: "Auto-publish" is on unless changed.
- The first organization to submit a repository owns its listing. The owner chose the organization named Kodpen in the portal (2026-12-08). He answers, confirms and submits (`workflow/decisions-made-product-69.md`).

Related: docs/memory/plans/claude-plugin-bundle.md, docs/memory/api/claude-plugin-census.md, docs/memory/api/claude-connector-listing.md, docs/memory/workflow/user-docs-pages.md
