---
name: visitor-content-blocker-hunt
description: Bug hunt of a visitor or site owner whose browser blocks ads and trackers (uBlock Origin, AdGuard, Brave, Firefox strict; 2027-01-01): what was fixed, what read clean, what was left
---

## What does a content blocker do to a Pinegrap site?
- It refuses requests whose address looks like an advertisement, a tracker, a cookie notice, a social button or a pop-up, and hides elements by their id or class.
- Rule: nothing is renamed or disguised to get round it; the software keeps working when something is refused.
