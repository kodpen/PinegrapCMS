---
name: studio-assistant-page-css-cascade
description: Where css_add writes a changed value of a page's own CSS: unchanged values left out, when a later rule outweighs it, never past the selector's own @media rule, the card's line (#21790)
module: designer_ai_css
---

## Which values of a sent rule are written?
- Only those that differ from what the selector says now in that same @media, its split rules and a list that holds it (`.a, .b` for `.a`) read together. A model sends the whole rule again; before, one changed value took all of them to the end of the CSS, behind the page's @media rules, and the phone's padding was gone (#21790).
- A longhand sent after its shorthand is written again with it when the shorthand moves.
- A dead value sent again as it stands (an @media rule that a later plain rule of the selector covers) is not brought to life: that needs `css` with `css_hash`.

## Where is a changed value written?
- In the last rule of that selector and @media that sets it; a new property in the last one that shows it. No second rule grows.
- When a later rule outweighs it: alone, after that rule, and taken from the older one. In front of the @media, @supports or @container that sets the property for the selector, never behind it.
- When the rule that outweighs it stands behind such a block, the value stays in its place.
- A plain rule of the selector behind the block, a list's (`.a, .k`) too, covers the block already: the change goes there.

## When does a later rule outweigh a changed value?
- It sets the same property (`_pg_dai_css_meet()`: a shorthand and its longhands; `border` and `border-radius` are apart), with the same `!important`, in the same @media or in none.
- Its specificity is equal. A less specific one never wins; a more specific one, or one with `!important`, wins from anywhere, so moving would not help.
- It holds in every state of the changed selector: `:hover`, `:focus-visible`, `:checked` outweigh no plain rule, another pseudo-element is another box.
- The two can meet on one element: not another tag or id. A class made of the changed one's name (`.card-dark`, `.card__title` for `.card`) is its variant or its part and is left to win.
- Two other classes (`.a`, `.b`) may stand on one element: held for outweighed, so the change shows.

## What is not decided, and stays in its place?
- A selector with `:is()`, `:where()`, `:has()`, `:not()` or `&`; a later rule that holds rules (nesting); a rule in another @media; `@layer`.
- A new @media block goes to the end, though a narrower block of the same selector stands before it: which of two conditions is narrower is not read.
- A plain longhand behind the block (`padding-left` after an @media's `padding`) counts as covering its shorthand; a list sent (`.a, .k`) of which one member's own rule stands behind the block goes in front of the block.
- A changed rule that holds rules itself is not written into: the change is a rule after it.

## What do the card and the model hear?
- The line "1 rule is written in another place of the page's CSS, where its new values show" (`steps.css.moved`), beside what changes and is added; the operation's own line names the selector.

## Tests?
- `tests/designer_ai_css_cascade_test.php`. 1,500 random pages read in Chromium at 390 and 1440 px (2026-12-26): 16 with a value lost, all of the two kinds above; before, 867.

Related: docs/memory/designer/studio-assistant-page-css.md
