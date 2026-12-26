<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the entry screens of the ERP module share about money paid on the
 * customer's behalf (includes/erp/on_behalf.php): the help sentence of the
 * switch, and the script that keeps "Tax taken back" off beside it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
    exit;
}

/**
 * The sentence that says what the switch is for, once on a screen.
 *
 * @return string  Plain text
 */
function erp_on_behalf_help()
{
    return lang('Money you pay for the customer and pass on without earning on it, such as a court fee or a customs duty.');
}

/**
 * The script of an expense's switch: a switch with data-pg-on-behalf-for
 * holds the "Tax taken back" switch of that id off, as the save stores it
 * (erp_on_behalf_expense_columns()), and gives back what it was when it is
 * turned off again. What it was stands in data-was-on, where a change of
 * category can write to it.
 *
 * @return string  HTML
 */
function erp_on_behalf_pair_script()
{
    return '
<script>
document.querySelectorAll("[data-pg-on-behalf-for]").forEach(function (mark) {
    var tax = document.getElementById(mark.getAttribute("data-pg-on-behalf-for"));
    if (!tax) {
        return;
    }
    var apply = function () {
        if (mark.checked && !tax.disabled) {
            tax.setAttribute("data-was-on", tax.checked ? "1" : "0");
            tax.checked = false;
            tax.disabled = true;
        } else if (!mark.checked && tax.disabled) {
            tax.disabled = false;
            tax.checked = tax.getAttribute("data-was-on") === "1";
        }
    };
    mark.addEventListener("change", apply);
    apply();
});
</script>';
}
