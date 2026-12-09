<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The one door of a classic style into the Page Design Studio. A designer
 * who opens a style row that is not a visual design in the editor
 * (edit_system_style.php?id=<style>: the designer home's card, the design
 * chooser, an old link) is sent to the move screen's dry run
 * (legacy_to_designer.php), where the style moves with the set it shares its
 * CSS and JS with. The editor's converting save belongs to the open the move
 * keeps for itself (?classic=1): a save that would turn a style into a
 * design is refused unless that open marked the style in the session.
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
 * Where the editor's open of a style row goes instead, or '' when the editor
 * opens it. Only a designer (role 0 or 1) opening a row that is not a visual
 * design is sent on; anyone else keeps the editor's own refusal, and the
 * move's ?classic=1 open and a shared component opened on its own are not
 * this door. A classic open of a row that is a visual design by now goes to
 * the editor of that design.
 *
 * @param int         $style_id
 * @param string|null $style_layout   the row's style_layout
 * @param int         $role           the user's role (0 administrator, 1 designer)
 * @param bool        $classic_open   ?classic=1 was asked
 * @param bool        $component_open ?component=<id> was asked
 */
function pg_classic_style_door($style_id, $style_layout, $role, $classic_open, $component_open)
{
    $style_id = (int)$style_id;
    if ($style_id < 1 || $component_open) return '';
    $designed = ((string)$style_layout === 'visual_designer');
    // A classic open of a row that is a design by now (converted in another
    // tab, the browser's history, an old link) opens the design itself; the
    // open would only refuse it as "already a design".
    if ($classic_open) return $designed ? 'edit_system_style.php?id=' . $style_id : '';
    if ($designed) return '';
    if ((int)$role > 1) return '';
    return 'legacy_to_designer.php?style=' . $style_id . '#ltd-dry-run';
}

/**
 * Why the editor does not open a style row for this operator, or '' when it
 * does: a manager or user (content level) opening a row that is not a visual
 * design. The save of such a row converts it, which only a designer may do
 * (includes/designer_screen.php), so the editor would refuse every Save after
 * the work was done. A shared component opened on its own draws in a design.
 *
 * @param string|null $style_layout   the row's style_layout
 * @param int         $role           the user's role (0 administrator, 1 designer)
 * @param bool        $component_open ?component=<id> was asked
 */
function pg_classic_style_open_refusal($style_layout, $role, $component_open)
{
    if ($component_open || (int)$role <= 1) return '';
    if ((string)$style_layout === 'visual_designer') return '';
    return lang('Only a designer can open a classic style in the Page Design Studio.');
}

/**
 * Why a save may not turn the style into a design, or '' when it may: a
 * conversion is the move's alone, so it needs the classic open of this
 * style in this session.
 *
 * @param bool $converting        the save would make a non-design row a design
 * @param bool $opened_as_classic pg_classic_style_opened()
 */
function pg_classic_style_convert_refusal($converting, $opened_as_classic)
{
    if (!$converting || $opened_as_classic) return '';
    return lang('This classic style moves to the Page Design Studio from the move screen, after its dry run.');
}

/** Marks a style as opened as classic (?classic=1) in this session. */
function pg_classic_style_opened_mark($style_id)
{
    $_SESSION['pg_classic_style_opened'][(int)$style_id] = 1;
}

/** Whether this session opened the style as classic. */
function pg_classic_style_opened($style_id)
{
    return !empty($_SESSION['pg_classic_style_opened'][(int)$style_id]);
}

/** Clears the mark once the save made the style a design. */
function pg_classic_style_opened_clear($style_id)
{
    unset($_SESSION['pg_classic_style_opened'][(int)$style_id]);
}
