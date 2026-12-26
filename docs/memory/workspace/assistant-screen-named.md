---
name: assistant-screen-named
description: A screen an assistant's answer names in bold or quotes without a link is linked, so its button stands under the answer; which names count
---

## What was wrong? (#21723)
- An answer said "open **Page Speed**" with no link, against its rule, so no button stood under it, while a report it read had one ("Open visitors").

## What happens now?
- `ws_talk_screens_named()` (`includes/workspace/assistant_talk_screens.php`), the last step of `ws_talk_screen_links_keep()`, links the name where it stands first; both answer roads pass it. The button then comes from `ws_talk_screen_link_buttons()` as for any linked screen; in a channel the link is the way.

## Which names count?
- The whole of what is marked in bold or quotes, equal to the name of a screen the asker may open (in the site's language or in English, any case).
- A name of more than one word counts by itself. A one-word name ("Orders") counts only beside the word screen (ekran, Bildschirm, pantalla, écran): in "**Orders**: 12" it is a word. "Page" is no such word: "the **Contact** page" is a page of the site.
- Code, a link's own words and a screen the answer links already stay as written. A screen they may not open gets no link.

## Tests?
- `tests/assistant_screen_links_test.php`.

Related: assistant-screen-links.md, assistant-screen-rights.md, ui/assistant-panel-cards.md
