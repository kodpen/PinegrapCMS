---
name: describe-made-site-hunt
description: Bug hunt of what "Build the site from a description" makes (2026-12-22): the site's own pages, free photos, home banner, pages the design has; what was fixed, what read clean, what was left
module: site_kit
---

## What was fixed (PR #17694)?
- A design whose layout is stored with the design, not with its page, counted as having no pages: its sign-in page or cart was made a second time (`site-run-held-pages.md`).
- The same in a design opened from a template made from one of the site's designs: its pages are keyed by their names, so no widget told what they were.
- A free photo that could not be downloaded left its picture a sample although others were found; now the next one stands in (`site-photos.md`).
- Six photos went to the first bands of a page; a later band kept sample pictures and the last line said no photo was found for it. Every band now keeps one.
- On a site with no upload limit a camera's original (several MB) stood on the page, and with a limit the picture's width and height were the original's.
- A camera's file name ("DSC_0042") or an empty title was the picture's alternative text.
- A plan name with `<` lost the rest of the word in the page's heading (`site-kit.md`).
- A banner the model sized small, or gave no size, was kept small and blurred; an answer that named "the <svg> element" before the drawing was not drawn, the draft spent (`site-banner.md`).

## What read clean?
- A whole kit opened from a plan (all parts, contact, shop and blog standing): no unfilled `{{…}}`, no setting or link to a page that is not made, one address a page.
- A page in the Recycle Bin is not the design's; its name counts as taken and the new page gets -2.
- The shop switched off between the plan and the run: its part is left out, at Publish too. Without AI, on hold or without the right: the banner's refusal with its reason, the photo stays.
- Rights: every request is a designer's (`pg_panel_designer()`); keeping a picture asks again at Apply.
- Published pages at 1440 and 390 px, light and dark: home with banner and photos, cart, checkout.

## What was left?
- Stop, "Go on" and the legal pages: #17611. The Assistant's added pages: #17612.
- In `style_designer_siterun.js`, held by #17611 then: a gallery's pictures past the third stayed samples (#17735, fixed: `site-photos-limits.md`); a search Openverse refuses is told as "no free photo was found" (#17736).
- An order view placed by hand does not tell the order page: the order e-mail places the same widget.
- A photo's title and the banner's words stay in the source's language, mostly English.

## Tests?
- `site_held_test.php`, `site_photos_test.php`, `site_banner_test.php`, `site_kit_test.php`.

Related: docs/memory/designer/describe-start-hunt.md, docs/memory/designer/site-run-held-pages.md, docs/memory/designer/site-photos.md
