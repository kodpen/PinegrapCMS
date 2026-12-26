---
name: speed-census-panel-content
description: Speed census (2026-12-25) of the panel's content and forms screens (pages, menus, forms, contacts, campaigns, calendars, bookings, users, visitors, dashboard): queries with 1 and 60 rows, worst first
---

## What was measured, and how?
- Sandbox (PHP 8.3, MariaDB 10.11 on the same machine), every query counted with its caller, the third opening. "1" is one row of each kind, "60" is 60 more; 5,000 visitors.
- "User" is role 3 with 60 folders, groups and calendars given; other rows are the administrator. About 35 to 40 queries are the panel's frame.
- "After" is an estimate: the count less the repeated reads. How each cut is made: [[speed-census-panel-content-cuts]], by its letter.

## Which screens ask once a row? Worst first
| Screen | 1 | 60 | CPU ms | Time ms | After | Cut | Held by |
|---|---|---|---|---|---|---|---|
| Calendars, month | 141 | 6,159 | 414 | 1,044 | 45 | A | 20779, 20842 |
| Calendars, week | 60 | 1,299 | 102 | 239 | 45 | A | same |
| Submitted Forms, User | 83 | 1,089 | 59 | 156 | 65 | B, C | - |
| Page editor, User | 146 | 839 | 85 | 142 | 150 | B, D | 20789 |
| Page editor | 138 | 491 | 96 | 139 | 135 | D | 20789 |
| Contacts, User | 58 | 576 | 37 | 92 | 55 | C, E | 20846 for C |
| Contacts | 50 | 250 | 35 | 71 | 50 | E | - |
| Create Page, User | 78 | 563 | 33 | 86 | 75 | C, F | 20846 for C |
| Create Page | 65 | 195 | 21 | 42 | 65 | F | - |
| Page properties (classic page) | 105 | 237 | 27 | 56 | 107 | F | - |
| Users | 56 | 537 | 34 | 68 | 50 | G | 20801 (`waf.php`) |
| Courses | 50 | 522 | 35 | 94 | 50 | H | - |
| One menu's items | 39 | 360 | 39 | 71 | 46 | done | 21015 |
| Edit Menu Item | 43 | 260 | 19 | 47 | 53 | done | 21015 |
| Edit Submitted Form, User | 107 | 348 | 33 | 70 | 105 | B, J | - |
| Edit User | 145 | 314 | 48 | 91 | 149 | K | 20839, 20853 |
| Pages, User | 63 | 285 | 29 | 58 | 58 | B | - |
| Edit Contact | 89 | 256 | 41 | 73 | 88-107 | done | 20846 |
| Application programmes, User | 44 | 238 | 19 | 45 | 45 | B | - |
| Edit event, User | 87 | 217 | 30 | 53 | 90 | C | 20779 |
| Create Campaign, User | 45 | 204 | 15 | 41 | 45 | C, E | - |
| Create Campaign | 41 | 141 | 19 | 52 | 42 | E | - |
| Create event, User | 49 | 180 | 17 | 38 | 50 | C | 20779 |
| Content review | 48 | 167 | 30 | 53 | 49 | L | - |
| Comments, User | 47 | 165 | 26 | 51 | 47 | B | - |
| Message templates | 44 | 164 | 15 | 33 | 46 | M | - |
| Create Contact, Import Contacts, Contact Groups, User | 42-44 | 142-144 | 12-18 | 26-31 | 45 | C | 20846 for C |
| Automatic campaign profiles | 40 | 131 | 25 | 42 | 42 | M | - |
| Campaigns | 52 | 112 | 31 | 62 | 52 | N | - |
| Calendars list, User | 42 | 107 | 16 | 28 | 43 | C | 20843, 20846 |

## Which are heavy without a row?
- Visitors, 30 days: 223 to 258 queries, 52 ms CPU, 255 ms; after, about 150 (cut O).
- Dashboard: 95 for the page, then its cards in one request of 192; cut P. Edit event 89, Edit Booking 66.

## Which are fine (under about 60, none a row)?
- Folders and files (44, but 1.2 MB of HTML with any number of rows), menus, fields, Submitted Forms, Pages, Comments and contact groups for the administrator, bookings (day, week, list), Sends, Automatic (60), SMS, surveys, visitor reports, short links, SEO audits, Search Console, accessibility, not-found log, experiments, dialogs, volunteer programmes.
