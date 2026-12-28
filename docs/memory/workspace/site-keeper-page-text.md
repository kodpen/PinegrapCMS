---
name: site-keeper-page-text
description: Page text in the Site keeper's permission: who may give it, what of a page it may change and what not, the pages left alone, where it reads the words, and the sentence of every "Not done" line
---

## Who gives it?
- Architect (2026-12-28): as Page design (`site-keeper-page-design.md`): at "Allow and start" and at "Add to the permission" the person may design pages (`ws_keeper_holder_area()`). Given by somebody below that, the plan does not hold the area and says so under "Left out". Afterwards the stored permission alone counts; when the giver loses the role the keeper goes on and the administrators get one mail (`ws_keeper_watch_givers()`).

## How does the keeper write without a designer's right?
- It gets no role. `ws_keeper_words_within()` (`site_keeper_words.php`) lets the pages the gate gives, for one call, and puts back what was let before however that call ends. `ws_assist_pt_allowed()` asks it for the keeper's viewer; every other right answers as before.
- It stands around `propose_page_text`, the check of the answer (`ws_assist_changes_input()`), the write (`ws_keeper_apply()`) and a person's press on the keeper's card. A direct `propose_change` of the kind is not offered.
- A run signs nobody in, so `pg_designer_page_access()` asks the keeper's own row for a page that is let; without that the save refuses every page.

## What may change?
- Words that stand on the page already. `ws_keeper_words_keep()`: the same tags and attributes in the same order, what a script or a style holds, `{var:N}`, `{{…}}` and `^^…^^`, link targets and addresses; in a Markdown text the same lines. Else refused, never cleaned.
- `ws_keeper_words_saved()` makes the page as the save will write it, puts the old words back and compares it with the page before: one difference refuses the write.
- Only `text` fields: the save takes nothing else from who may not design pages, so a picture's description, a tooltip or a label is neither shown nor found (`ws_keeper_words_shown()`). On three shipped templates that left 1,786 of 1,943 texts (2026-12-28).

## Which pages?
- Those the duty names. Never a page of the cart, the checkout or the payment, a legal page, or one a person named as never touched (`ws_keeper_words_never()`), also with a "Do not touch" line taken off. The home page's words may change, its design not.

## Where does it read the words?
- `read_record` of a page gives them as stored (`words`, at most `WS_KEEPER_WORDS_READ` 60,000 characters, the rest counted in `words_note`), to a duty that holds the area at any level and to its rehearsal.

## What holds a write?
- The second check, the trial week, the ceilings, two undone changes, Undo: as for any change. After words from outside it stays a proposal.
- The page open in the Studio, or a text the Content rules leave to a person: "Not done: the words of the page were not changed" with the page and the reason, no card.
- The look after a publication (`site-keeper-look-after.md`) opens what was published, not a changed text.

## What does a "Not done" line say?
- `ws_assist_record_sentence()` has a sentence for every reason. A code without one reads as "outside the permission", so a test reads the codes out of the source and wants each its own.
- "The site's settings" only when a setting holds the change. `ws_keeper_held_apart()` names the rest: the right is missing, the record is not there, a template page, a page left alone.
- A run that changed nothing because something was held says "Nothing was changed", not "Nothing to do" or "Rejected" (`ws_assist_job_pill()`).

## What does no duty hold?
- A new form (`form_new`), architect (2026-12-28): only who may design pages makes one, and nothing lets the keeper through. `ws_keeper_area_open()` leaves it out, "left out, as only a person does it"; a stored plan loses it as it is read (`ws_keeper_duty()`), with the same note.
- A test walks every offered area: a new one is red until the keeper's account may do its kinds or its own way is named.

Tests: `tests/site_keeper_words_test.php`.
