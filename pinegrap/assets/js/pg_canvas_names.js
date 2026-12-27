/**
 * Pinegrap - Enterprise Website Platform
 *
 * The name a published page gives a design's own scripts, for the visual
 * editor's canvas: software_$, the software's own jQuery with jQuery UI,
 * taken off window.jQuery and window.$ so the design's copy can have them.
 * The canvas loads it right after those two files and ahead of the design's
 * scripts (_sdCanvasPageNames() in style_designer.src.js), and the Preview
 * window in its head (_sdPreviewPageNames()); no page of the site loads it.
 *
 * It is the line of frontend.src.js that makes the name, and nothing else of
 * that file: the rest starts the toolbar, the edit regions and the checkout
 * fields and asks the server, which nothing may do on the canvas.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

var software_$ = jQuery.noConflict(true);
