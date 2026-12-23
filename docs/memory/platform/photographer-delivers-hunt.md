---
name: photographer-delivers-hunt
description: Bug hunt of one story (2026-12-23, #19056): a photographer delivers a shoot to a client, from the upload to the Recycle Bin; what was fixed, what held, what was left
---

## What was walked?
- On a sandbox with the Photography Studio template, as the photographer, the client on a phone and a stranger.
- The studio: the sample folder duplicated, 42 camera pictures and later 120 at once (6,000 px, turned, names already taken, one HEIC, one cut short), two accounts, two pictures replaced, eight moved to a public gallery and one back, a ZIP, the folder binned, one picture dragged out, the folder restored.
- The client: the proof selection form, a print bought twice with a picture's number, access ended and given again, the account's address changed.

## What was fixed?
- The upload notice that lists renamed files grew past the window; its Close was above the top edge and the notice stayed until a reload. The text of a toast scrolls now (`ui/panel-toasts.md`).
- A classic photo gallery page sent every photo whole as its thumbnail (`designer/photo-gallery-classic-page.md`).
- A HEIC photo and a JPEG cut short were stored without a word; the engine then wrote the cut one again as a whole file with a grey rest. The upload answers a warning (`platform/heic-photo-refused.md`).
- A view right opens nothing while the folder is in the Recycle Bin (`platform/folder-private-access-walk.md`).
- Tests: `tests/photographer_delivers_test.php`.

## What held?
- Taken names: another client's IMG_0013.JPG is never touched, the new one is IMG_0013[1].JPG and the notice says so.
- A picture replaced under its name (old one to the bin, new one uploaded) shows at once in the gallery widget, the classic page and its small copies.
- Ended access: page and picture say the day it ended; given again, both open. An old link of a signed-out client leads through sign-in to the page.
- The changed address: private folder, My Selections and the selection's page stay with the account.
- Two prints of one product ask a number each at the checkout.
- Moved to the public gallery and back: the address is the same, both galleries follow at once, small copies follow the folder's access. No site map lists pictures.
- A picture inside a binned folder cannot be restored alone, the refusal says how; dragged out it lands in the new folder and opens. The folder comes back with its readers and end dates.
- The ZIP of the folder holds every file as stored; it is private as its folder.

## What was left?
- #19082: the upload window does not say that a picture was made smaller by the site's upload cap (2,560 px on a new site), so "full size" is not the camera's.
- The checkout offers the contact's e-mail after Edit User changed the account's: the owner's question of `core/email-address-moved.md`.
- Every private picture opened writes a Site Log line, small copies too: a gallery of 400 writes 400. As built.
- Not tried: a real iPhone, a real HEIC, a CDN in front, a paid order.

Related: docs/memory/designer/design-template-photo.md, docs/memory/platform/file-replaced-same-name-hunt.md, docs/memory/ui/explorer-upload-copy-rename-hunt.md
