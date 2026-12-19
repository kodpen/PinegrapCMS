---
name: studio-assistant-check-hunt
description: Bug hunt of the Studio Assistant's server check after a proposal, the fixes it offers and the browser result read back (#16974): what was fixed, what read clean, what was left
module: designer_ai_check
---

## What was fixed (#16974)?
- A link or picture into the Recycle Bin (or a page in an archived folder), and a link kept by such a page's id, passed: the check now answers as a visitor meets it (`pg_link_seo_verdict()`).
- A link to a form record under a form list view page (`/blog/first-post`) read "leads to no page": the form names were never passed to the resolver.
- A link a short link pattern (`old-blog/*`) redirects read "leads to no page".
- `#faq` read "leads to no element" when the id was in a text's markup or inside a placed shared component.
- In a text, `<a id="top">` with no href read "A link has no address", and `data-href` was taken for the href.
- "Fix what is found" took the browser problems of the newest proposal whose steps held the word "browser" (a dismissed or open one); now of the newest applied one only.
- A list where a word belongs (`sharedName`, `tag`, a finding's text, an operation's `finding`) gave PHP warnings.

## What read clean?
- Queries: a fixed number a check (names, pages, files, patterns, components), none per node.
- Only new problems by kind, code and value; the cut at 12 and the card's line; the assistant's brief.
- Letter case, language prefix, old `/pages/` addresses, mailto, tel, javascript, other hosts (link resolver).
- Sample text ("lorem ipsum", "dolor sit amet"); `url()` of the page CSS, `data:` left out.
- Fix: cleaning, numbering, the brief, the size refusal and `@media` reading, the card's lines.
- Browser: the result's cleaning and limits, its lines, the card's line, the tool result, save only on an open proposal.

## What was left?
- `pg_design_ai_island_kind()` in `designer_ai.php` casts a list `type` or `contentType` to a string with a warning (held by an open PR then): a `bug` issue.
- The resolver still counts a recycled or expired short link by name as reached (`link-resolve-router-forms.md`).
