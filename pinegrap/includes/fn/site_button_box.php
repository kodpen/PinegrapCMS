<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The link to the AI agent guide in the button box over a site page
 * (#software_pinegrap_button_container, get_page.php): its markup and its
 * rules. The box is drawn for signed-in staff alone, and so is this.
 *
 * Loaded where it is needed (require_once), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The icon link. Its name is in the panel's language also on a page drawn
 * in another one: staff read it, not the page's visitors.
 *
 * @param string $url pg_agent_guide_url()
 * @return string HTML
 */
function pg_site_box_guide_html($url)
{
    $name = h(pg_staff_lang(function () {
        return lang('AI agent guide');
    }));

    return '<a id="software_agent_guide_link" href="' . h($url) . '" target="_blank" rel="noopener" title="' . $name . '" aria-label="' . $name . '"></a>';
}

/**
 * The link's rules, for the style block of the box. The page brings its own
 * rules for links, some with !important, so everything is set back first and
 * the link is drawn as the buttons beside it are: 32 by 40 pixels with the
 * icon as its ground.
 * The icon is bi-robot; a site page may not carry the icon font.
 *
 * @return string CSS without an apostrophe
 */
function pg_site_box_guide_css()
{
    return '
            #software_pinegrap_button_container #software_agent_guide_link{
                all: initial !important;
                box-sizing: border-box !important;
                display: block !important;
                flex: 0 0 auto !important;
                width: 32px !important;
                height: 40px !important;
                margin: 6px 7px 0 0 !important;
                cursor: pointer !important;
                background: var(--pg-sp-bg, #fff) url("data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSIxNiIgaGVpZ2h0PSIxNiIgZmlsbD0iIzE5NzZkMiIgdmlld0JveD0iMCAwIDE2IDE2Ij48cGF0aCBkPSJNNiAxMi41YS41LjUgMCAwIDEgLjUtLjVoM2EuNS41IDAgMCAxIDAgMWgtM2EuNS41IDAgMCAxLS41LS41TTMgOC4wNjJDMyA2Ljc2IDQuMjM1IDUuNzY1IDUuNTMgNS44ODZhMjYuNiAyNi42IDAgMCAwIDQuOTQgMEMxMS43NjUgNS43NjUgMTMgNi43NiAxMyA4LjA2MnYxLjE1N2EuOTMuOTMgMCAwIDEtLjc2NS45MzVjLS44NDUuMTQ3LTIuMzQuMzQ2LTQuMjM1LjM0NnMtMy4zOS0uMi00LjIzNS0uMzQ2QS45My45MyAwIDAgMSAzIDkuMjE5em00LjU0Mi0uODI3YS4yNS4yNSAwIDAgMC0uMjE3LjA2OGwtLjkyLjlhMjUgMjUgMCAwIDEtMS44NzEtLjE4My4yNS4yNSAwIDAgMC0uMDY4LjQ5NWMuNTUuMDc2IDEuMjMyLjE0OSAyLjAyLjE5M2EuMjUuMjUgMCAwIDAgLjE4OS0uMDcxbC43NTQtLjczNi44NDcgMS43MWEuMjUuMjUgMCAwIDAgLjQwNC4wNjJsLjkzMi0uOTdhMjUgMjUgMCAwIDAgMS45MjItLjE4OC4yNS4yNSAwIDAgMC0uMDY4LS40OTVjLS41MzguMDc0LTEuMjA3LjE0NS0xLjk4LjE4OWEuMjUuMjUgMCAwIDAtLjE2Ni4wNzZsLS43NTQuNzg1LS44NDItMS43YS4yNS4yNSAwIDAgMC0uMTgyLS4xMzUiLz48cGF0aCBkPSJNOC41IDEuODY2YTEgMSAwIDEgMC0xIDBWM2gtMkE0LjUgNC41IDAgMCAwIDEgNy41VjhhMSAxIDAgMCAwLTEgMXYyYTEgMSAwIDAgMCAxIDF2MWEyIDIgMCAwIDAgMiAyaDEwYTIgMiAwIDAgMCAyLTJ2LTFhMSAxIDAgMCAwIDEtMVY5YTEgMSAwIDAgMC0xLTF2LS41QTQuNSA0LjUgMCAwIDAgMTAuNSAzaC0yek0xNCA3LjVWMTNhMSAxIDAgMCAxLTEgMUgzYTEgMSAwIDAgMS0xLTFWNy41QTMuNSAzLjUgMCAwIDEgNS41IDRoNUEzLjUgMy41IDAgMCAxIDE0IDcuNSIvPjwvc3ZnPg==") no-repeat center !important;
            }
            /* The mark some themes put on links that open a new tab. */
            #software_agent_guide_link::before,
            #software_agent_guide_link::after{
                content: none !important;
            }
            /* Every button of the box: inside it, since the box cuts off what
               stands out, and in one colour that reads on the light and the
               dark box; a theme ring is made for the ground of the page. */
            #software_pinegrap_button_container button:focus-visible,
            #software_pinegrap_button_container #software_agent_guide_link:focus-visible{
                outline: 2px solid #1976d2 !important;
                outline-offset: -2px !important;
            }
            #software_pinegrap_button_container.collapsed #software_agent_guide_link{
                display: none !important;
            }
    ';
}
