<?php
/**
 * Provide a admin area view for the plugin
 *
 * This file is used to markup the admin-facing aspects of the plugin.
 *
 * @link       http://nabillemsieh.com
 * @since      1.0.0
 *
 * @package    WP_Smart_Image_Resize
 * @subpackage WP_Smart_Image_Resize/templates
 */

use WP_Smart_Image_Resize\RegenerateThumbnails;

$activeTab = isset($_GET[ 'tab' ]) ? $_GET[ 'tab' ] : 'general';

?>
<div class="wrap">
    <?php /* block-p */
/* #block-p */ ?>
    <?php /* block-f */ ?>
    <h1>Smart Image Resize for WooCommerce</h1>
    <?php /* #block-f */ ?>
    <h2 class="nav-tab-wrapper">
        <a href="?page=wp-smart-image-resize&tab=general"
           class="nav-tab <?php echo $activeTab === 'general' ? 'nav-tab-active' : '' ?>">General Settings</a>
        <a href="?page=wp-smart-image-resize&tab=regenerate_thumbnails"
           class="nav-tab <?php echo $activeTab === 'regenerate_thumbnails' ? 'nav-tab-active' : '' ?>">Regenerate
            Thumbnails</a>
    </h2>

    <?php if ($activeTab === 'general'): ?>
        <form method="post" action="options.php">
            <?php
            settings_fields(WP_SIR_NAME);
            do_settings_sections(WP_SIR_NAME);
            submit_button();
            ?>
        </form>

    <?php else: ?>
        <div class="wp-sir-regenerate-thumbnails" style="padding:10px">
            <p>Click on "Regenerate Now" button to regenerate your shop thumbnails to match your settings.</p>
            <div id="wp-sir-regenerate-progress-bar" style="display:none">
            </div>
            <div id="wp-sir-regenerate-progress-label" style="font-size: 16px;
    margin-top: 10px;"></div>

            <div style="display:flex; align-items:center;margin-top:20px">
                <button type="button" class="button-primary" id="wp-sir-start-regenerate">Regenerate Now</button>
                <button type="button" class="button-primary" id="wp-sir-pause-regenerate" style="display:none">Pause
                </button>
                <button type="button" class="button-primary" id="wp-sir-resume-regenerate" style="display:none">Resume
                </button>
                <!-- <button type="button" class="button" style="margin-left:10px;
            <?php //echo RegenerateThumbnails::isRunningInBackground()? 'display:none': '' ?>
            
            " id="wp-sir-regenerate-in-background">Run in background</button>
            <button type="button" class="button" style="margin-left:10px;
              <?php //echo !RegenerateThumbnails::isRunningInBackground()? 'display:none': '' ?>
            " id="wp-sir-cancel-regen-in-background">Cancel background regeneration</button> -->


            </div>
        </div>


    <?php endif; ?>

</div>