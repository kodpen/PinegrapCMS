<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// The star a comment or review form asks for. The form starts with no star
// chosen, and on a page with stars a comment is not sent without one: a
// preset star would be published as the writer's own. The comments widget,
// the classic comments block and add_comment.php ask here.
//
// Not in the functions.php manifest: loaded with require_once by those three.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * What a form without a star is told, by the browser and by the server.
 *
 * @return string plain text
 */
function pg_comment_star_words()
{
    return lang('Please choose a star rating.');
}

/**
 * The mark a comment form carries when its design draws no stars on a page
 * that has them on (the hidden field no_stars). It is signed for the page, so
 * a post cannot leave the stars out by claiming it had none to show. Pure but
 * for the site's key.
 *
 * @param int $page_id
 * @return string
 */
function pg_comment_no_stars_mark($page_id)
{
    return hash_hmac('sha256', 'comment-no-stars:' . (int) $page_id, defined('ENCRYPTION_KEY') ? (string) ENCRYPTION_KEY : '');
}

/**
 * Whether a posted comment lacks the star it needs: the page takes comments
 * with stars, and the post is no question, no reply and not from a form that
 * shows no stars.
 *
 * @param array $post comments, comments_rating (the page's), rating
 *                    (pg_comment_rating_value()), parent_id and no_stars (as
 *                    posted), question (bool), page_id
 * @return bool
 */
function pg_comment_star_missing($post)
{
    if (empty($post['comments']) || empty($post['comments_rating']) || ((int) $post['rating'] > 0) || !empty($post['question'])) {
        return false;
    }

    // A parent that names no comment is refused further on.
    if (pg_comment_parent_posted_id($post['parent_id']) !== 0) {
        return false;
    }

    return !is_string($post['no_stars']) || !hash_equals(pg_comment_no_stars_mark($post['page_id']), $post['no_stars']);
}

/**
 * The sentence under the stars, and the script that shows it when the browser
 * holds the form back. It is hidden until a star is missing.
 *
 * Reply points the same form at a comment by its parent_id alone
 * (frontend.src.js), and a reply needs no star: the script asks for one or
 * not as the send button is pressed, which is before the browser checks the
 * form (Enter in a field presses it too). The sentence stands in for the
 * browser's own bubble, which speaks the browser's language and would cover it.
 *
 * @param string $id    the id the group names in aria-describedby
 * @param string $error the server's refusal, plain text; '' for none
 * @return string HTML, to stand right after the radio group
 */
function pg_comment_stars_note_html($id, $error)
{
    return '<div id="' . h($id) . '" class="invalid-feedback' . (($error === '') ? '" hidden' : ' d-block"') . ' data-pg-comment-stars-note>'
        . h(($error === '') ? pg_comment_star_words() : $error) . '</div>'
        . '<script>(function (note) {
            if (!note || !note.hasAttribute("data-pg-comment-stars-note")) { return; }
            var group = note.previousElementSibling, form = note.closest("form"), radios = group.querySelectorAll("input[name=rating]");
            var tell = function (on) {
                note.hidden = !on;
                note.classList.toggle("d-block", on);
                if (on) { group.setAttribute("aria-invalid", "true"); group.setAttribute("aria-describedby", note.id); }
                else { group.removeAttribute("aria-invalid"); group.removeAttribute("aria-describedby"); }
            };
            if (!form) { return; }
            radios.forEach(function (radio) {
                radio.addEventListener("invalid", function (event) {
                    event.preventDefault();
                    tell(true);
                    var first = Array.prototype.find.call(form.elements, function (field) { return field.willValidate && !field.validity.valid; });
                    if (first === radio) { radio.focus({preventScroll: true}); group.scrollIntoView({block: "center"}); }
                });
                radio.addEventListener("change", function () { tell(false); });
            });
            form.addEventListener("click", function (event) {
                if (!event.target.closest("[type=submit]")) { return; }
                var parent = form.querySelector("input[name=parent_id]"), asked = !parent || !(parseInt(parent.value, 10) > 0);
                radios.forEach(function (radio) { radio.required = asked; });
                if (!asked) { tell(false); }
            }, true);
        })(document.currentScript.previousElementSibling);</script>';
}
