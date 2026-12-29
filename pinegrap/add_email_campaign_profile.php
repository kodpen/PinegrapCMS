<?php
/**
 * PineGrap - Enterprise Website Platform
 *
 * Originally developed as LiveSite by Camelback Web Architects.
 * Since 2017, maintained and evolved by Erdal Güral (Kodpen) under the name PineGrap.
 * The final LiveSite update (2019) has been integrated into PineGrap.
 * LiveSite remains available as a separate downloadable legacy version.
 *
 * @author      Camelback Web Architects
 *              Erdal Güral (Kodpen)
 * @link        https://livesite.com
 *              https://kodpen.com
 * @copyright   2001–2019 Camelback Consulting, Inc.
 *              2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

include('init.php');
$user = validate_user();
validate_email_access($user);

// A site with no profile left has no profile screens: the flows they
// became are on the Automatic sends tab.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_profile_switch.php');
pg_profile_flow_screen_go();

include_once('liveform.class.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/email_campaign_profile_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_words.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_profile_start.php');
$liveform = new liveform('add_email_campaign_profile');

// If the form was not just submitted, then show form.
if (!$_POST) {
    $plain_text_email_campaign_footer = db_value("SELECT plain_text_email_campaign_footer FROM config");

    // If there is a plain text footer, then deal with it.
    if ($plain_text_email_campaign_footer != '') {
        // If the form has not been submitted yet, or the body is equal to the 
        // plain text footer without any of the new lines at the beginnning,
        // then prefill body with plain text footer.
        // If there was an error the liveform class will remove the extra lines
        // at the beginning of the plain text footer, so that is why we have to add the
        // footer again in that case.
        if (
            ($liveform->field_in_session('name') == false)
            || ($liveform->get_field_value('body') == trim($plain_text_email_campaign_footer))
        ) {
            $liveform->assign_field_value('body',
                "\n" .
                "\n" .
                "\n" .
                $plain_text_email_campaign_footer);
        }
    }

    echo
    pg_page_shell(
        array(
            'title'=> lang('Create Campaign Profile'),
            'extra classes'=>'campaign pg-measure-edit',
            'icon'=>'campaign', 
            'heading'=> lang('Create Campaign Profile'),
            'heading_description' => lang('Setup a Campaign to be created automatically when a certain action is completed (e.g. Visitor reserves Calendar Event).'),
            'cancel'=>array('enable'=>'true','url'=>'view_email_campaign_profiles.php')
        ,
            'breadcrumb' => array(array('label' => lang('My Campaign Profiles'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_email_campaign_profiles.php'), array('label' => lang('Create Campaign Profile'))),
        )
    )    . '
<main id="content" class="container-fluid">
    ' . $liveform->output_errors() . '
    ' . $liveform->get_warnings() . '
    ' . $liveform->output_notices() . '
    ' . pg_email_campaign_profiles_wait_note(email_campaign_job_enabled(), $user) . '
    <form action="add_email_campaign_profile.php" method="post" data-pg-profile-starts="' . h(json_encode(pg_campaign_profile_starts())) . '">
        ' . get_token_field() . '
        <div class="row">
            ' . pg_email_campaign_profile_form_cards($liveform, $user) . '
            <div class="col-12 order-3 position-sticky" style="bottom:0; z-index:3;">
                <nav class="buttons navigation text-center mb-7" aria-label="' . h(lang('data edit buttons')) . '">
                    <div class="container">
                        <div class="btn-group flex-wrap justify-content-center">
                            <button type="submit" id="create_button" name="submit_create" value="Create" class="btn my-1 btn-solid theme-success"><span class="bi bi-plus-circle me-3"></span><span class="pg-btn-label">' . lang(array('string'=>'Create') ) . '</span></button>
                        </div>
                    </div>
                </nav>
            </div>
        </div>
    </form>
</main>' .
    output_footer();
    
    $liveform->remove_form();

// Otherwise the form was just submitted, so process form.
} else {
    validate_token_field();

    // The form draws no list: a field posted as one is refused before it
    // reaches the session.
    pg_request_refuse_lists($liveform, 'add_email_campaign_profile.php');
    
    $liveform->add_fields_to_session();

    pg_email_campaign_profile_form_validate($liveform);

    // If there is an error, forward user back to previous screen.
    if ($liveform->check_form_errors() == true) {
        header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/add_email_campaign_profile.php');
        exit();
    }

    pg_email_campaign_profile_save(0, pg_email_campaign_profile_form_columns($liveform), (int) $user['id']) or output_error('Query failed.');

    log_activity(lang(array('string'=>'campaign profile ({var:1}) was created','vars'=>$liveform->get_field_value('name'))), $_SESSION['sessionusername']);
    
    $liveform->remove_form();
    $liveform_view_email_campaign_profiles = new liveform('view_email_campaign_profiles');
    $liveform_view_email_campaign_profiles->add_notice(lang('The campaign profile has been created.'));

    // Forward user to view email campaign profiles screen.
    header('Location: ' . URL_SCHEME . HOSTNAME . PATH . SOFTWARE_DIRECTORY . '/view_email_campaign_profiles.php');
    exit();
}
