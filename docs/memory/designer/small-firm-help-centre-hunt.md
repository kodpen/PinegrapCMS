---
name: small-firm-help-centre-hunt
description: Bug hunt of a small firm's help centre (2026-12-24): an article's old address, links to a withdrawn article, votes, a support request, two languages; what read clean and what is left
module: record_old_address, link_resolve
---

## What was walked?
- The "Help centre" set (`help-centre-collections.md`) on a sandbox: six categories, forty articles, a contact form that opens a support request, Turkish as a second language with half of the articles translated.
- An article is found, read and voted on; who was not helped writes to the team; the article is then renamed, moved, withdrawn, put behind a sign-in or left to grow old.

## What did it fix? (#19469)
- A draft saved under a renamed article's earlier title turned that article's old address into a 404 (`platform/record-rename-address.md`).
- The SEO audit passed a link to a withdrawn article, so nobody learned that other articles still sent readers to a 404 (`visitors/seo-link-router-parity.md`).

## What read clean?
- A renamed article: 301 from the old address, also under the language directory and with the query string kept.
- A withdrawn article leaves the lists, the suggestions, the search and the sitemap; a moved one changes section and breadcrumb at once.
- An article page in a private folder: search, suggestions, feed of that page, lists, breadcrumbs and sitemap show a stranger nothing.
- Votes by mouse and by keyboard (the focus goes to the thank-you text); the counts on the record list equal the stored answers.
- The support request names the article it was sent from.
- Content review lists the overdue article with its person.
- A tagged article in a saved reply reaches the customer as its title, a typed address as typed.

## What was left?
- Open as `bug` issues, their files being held: the RSS sentence for a form without a description field (#19497), and the editor's Anchor button whose mark the site removes (#19498).
- A link to an article that never existed still passes the SEO audit; Addresses not found lists it once somebody follows it.
- On paper the site's print sheet hides the Yes and No buttons and the question above them stays: the text belongs to the design.
- A wide table in an article scrolls the phone page sideways unless the design gives the article body the rule the News and Magazine templates have (`table{display:block;overflow-x:auto}`).

Tests: `tests/record_old_address_test.php`, `tests/seo_link_router_parity_test.php`.

Related: docs/memory/designer/help-centre-collections.md, docs/memory/designer/help-centre-grows-hunt.md, docs/memory/designer/kb-votes-helpful.md
