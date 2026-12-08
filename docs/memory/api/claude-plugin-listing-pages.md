---
name: claude-plugin-listing-pages
description: The Claude plugin's public pages, live since 2026-12-08: all on pinegrap.com, /claude for setup, /claude-privacy for the privacy policy, /contact for support; what each holds and what is still missing
---

## Where are the plugin's pages?
- Owner (2026-12-08): "paylaşılacak sayfaların kodpen.com da olması daha makülse … tercih sende". Architect (2026-12-08): all on pinegrap.com.
- Setup and use: `https://pinegrap.com/claude`, a documentation page, "Claude" in the Docs menu right after API.
- Privacy policy: `https://pinegrap.com/claude-privacy`, a page of its own, outside the Docs menu, linked from `/claude`.
- Support: `https://pinegrap.com/contact`. Home page: `https://pinegrap.com/`.
- Both pages are live since 2026-12-08, published on the owner's word ("Evet, yayınla"); `plugin.json` names the three addresses.

## Why pinegrap.com and not kodpen.com?
- The plugin carries the product's name, and user documentation is only on pinegrap.com (`workflow/owner-rules.md`), so a reviewer and a user find the manifest's addresses on one site.
- pinegrap.com is English at its root; kodpen.com is Turkish at its root with English under `/en/`, so a page there is written twice.
- kodpen.com keeps a privacy page for Kodpen's Chrome extensions. The plugin's policy names Kodpen as its publisher and links kodpen.com's privacy policy for sites Kodpen hosts.

## What does /claude hold?
- What the plugin is, what a site needs (2026.4.10 or newer, https, a sign-in application), connecting in Claude and in Claude Code, the eight skills and two commands, how the skills behave, where data goes, ending the connection, troubleshooting.
- Written for the released version: what only 2026.11.0 has (the "AI assistant with sign-in" card, the "Connect to Claude" button) stands under the version note.
- A note says the plugin is on its way to Claude's directory and that a site connects without it. It is removed the day the plugin is listed.
- It has no Markdown copy (`/docs-claude.txt`) and no line in `/llms.txt` yet; its header links `llms.txt` only.

## What does the privacy policy say?
- The plugin is a set of skills; the person connects their own site themselves, and no program runs on their machine.
- Data goes between Claude and the person's site only; Kodpen runs no server between them, receives nothing and keeps nothing.
- The site's owner answers for the personal data on the site.
- The access is taken back on the site (Connected applications, End connection; an administrator under Application Access) or in Claude by disconnecting or removing the connector. Removing the plugin ends no connection: it takes away the skills.

## Who changes the text?
- The approved text is `PRIVACY.md` on `main` of the plugin's repository; the page is the same text, word for word. The branch `site-connection` keeps the wording of the version that carries the server.
- A change to what the policy claims is read by the owner before it is written, in the file and on the page together (`workflow/decisions-made-product-189.md`).
- If a later version of the bundle sends anything elsewhere, the policy and the form's answers change first (`claude-plugin-directory-form.md`).

Related: docs/memory/plans/claude-plugin-bundle.md, docs/memory/api/claude-plugin-directory-form.md, docs/memory/api/claude-plugin-census.md, docs/memory/workflow/user-docs-pages.md
