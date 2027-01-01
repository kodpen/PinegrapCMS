---
name: site-keeper-second-links
description: Site keeper: a link to an open page of the site, put on or taken off a standing sentence, makes it no new one for the second check; which addresses count, at most three a change
---

## When is a linked sentence still an old one?
- Where its text is letter for letter the same and the change only put a link on words of it or took one away. Code compares, no model is asked. The check is told under `WS_KEEPER_LINKED_KEY` that neither the sentence nor the link needs a source; whether the change is suitable stays its own word.
- Architect (2027-01-01): only in a run that read nothing on the web itself: no source, page, research or web search, and a config that can be read (`ws_keeper_facts_read_outside()`). Who wrote an article the run opened is not asked. Any other run goes the usual way: the sentence is new.
- A changed address on a standing link, a link moved inside its sentence, a word altered beside it, and a link over two sentences or round a picture alone: the sentence is new.
- Before, every sentence a link was put on was asked for a source, so a duty that only links old articles got nothing applied (#24365).

## Which links count?
- The tag is `<a href="…">` and nothing else. Architect (2027-01-01): an attribute that carries text is a new word.
- `ws_keeper_links_path()` (pure) reads the address: a path from the root (`/about`, `{path}about`), or the site's own scheme and host letter for letter. Not a name without a slash, `//host`, a port, a user, a query, a `#`, a backslash, an entity, a control sign, `.` or `..`, a closing slash, the home page (`/`), or percent signs that are not how the site itself writes the name.
- `ws_keeper_links_open()`: a page or an article at its own address that any visitor opens now (`ws_keeper_look_address()`). A file, a short link, a product, a page in another language, a closed or a missing page is none.
- A link taken away counts by the same rule, so a link to a page that is gone is not taken out this way.

## How many?
- Architect (2027-01-01): at most three new links in one change (`WS_KEEPER_LINKS_MOST`), over all its fields; more waits for a person (reason `many_links`), the check is not asked. Why: a comment or a mail the run read must not fill an article with links. The number may be changed with a reason.
- `ws_keeper_links_held()` counts the links whose words had none before, wherever they lead, in a run that read nothing on the web; a mended address is no new link. It stands beside the lost source (`ws_keeper_held_more()`), before the check.

## What is known to be open?
- With "May change the site, answer and publish after reading from outside" on, a comment or a mail the run read can influence which page of the site's own is linked. With it off such a run waits for a person anyway (`job-outside-words-switch.md`).

Tests: `tests/site_keeper_second_links_test.php`.
Related: docs/memory/workspace/site-keeper-second-old-sentences.md, docs/memory/workspace/site-keeper-second-facts-standing.md
