---
name: design-template-ads-and-queue
description: A design template's sample ad region with its ads (ad_regions) and closed walk-in queue place (queue_places): keys, placeholders, who gets them, a queue link left out
---

## How does a template bring an ad region?
- `'ad_regions' => array('<key>' => array('name' => 'magazine-home', 'behavior' => array(…), 'ads' => array(…)))`, made by `_pg_tpl_ad_regions()` (`includes/fn/designer.php`).
- `name` follows the Ad Region screen: English letters, digits and dashes, no underscore and no space. Do not put it through `lang()`: a refused name makes nothing.
- `behavior` takes the screen's fields (`display_type`, `transition_type`, `slideshow`, `slideshow_interval`…); unset it is static, slide, continuous. For ads that turn: `'display_type' => 'dynamic', 'slideshow' => '1', 'slideshow_interval' => '6'`.
- An ad: `name` (unique on the site; a taken name is skipped), `content` and `caption` as HTML with the template's placeholders (`{{page:<key>}}`, `{{site_name}}`, escaped), `label`. Their order is the sort order.
- The Ad Region widget takes `'ad_region_name' => '{{ad_region:<key>}}'`: the region's name, '' without one, and then it draws nothing.

## How does a template bring a queue place?
- `'queue_places' => array('<key>' => array('name', 'address', 'services', 'hours', 'desks'))`, made by `_pg_tpl_queue_places()`. `services`: rows of `name`, `letter`, `minutes` (a missing or repeated letter becomes the next free one). `hours`: weekday 1 to 7 => list of from and to, e.g. `1 => array(array('09:00', '17:00'))`. `desks`: names, each serving every service.
- It is closed. With services, hours and a desk given, "Open the queue" on the place's screen asks for nothing more. Until then `queue.php` says that numbers are not given now.
- A link: `queue.php?place={{queue_place:<key>}}` under the software directory. Without the place the node that holds the link goes with its children (`_pg_tpl_drop_queue_links()`), in pages, widgets and shared parts; an ad's HTML is not cut, so there the number becomes 0.

## Who gets them?
- An ad region: a designer or an administrator, while Ads is on. A place: role 0 to 2, while Calendars is on. A module counts as on when the template's `features` (`'ads'`, `'calendars'`) switch it on at Publish. Otherwise nothing is made and the template still opens.
- Found again by name, then left alone, ads, status and desks included. Leaving without Publish does not take them back, as with the catalog.
- The site kit, the capabilities and the feature pages carry neither.

## How does the window say it?
- The window that opens a template lists neither the catalog nor the contact groups by itself: a template names what it makes in its `highlights`, these too.
- The widget's Ad Region list in the editor shows a region made by this opening as "(not found)" until the editor is loaded again; the ads draw all the same.

## Tested?
- `tests/design_template_samples_test.php`; tried on a sandbox in English and Turkish.

Related: docs/memory/designer/design-templates-catalog-and-look.md, docs/memory/designer/ad-region-widget.md, docs/memory/commerce/walk-in-queue-places.md
