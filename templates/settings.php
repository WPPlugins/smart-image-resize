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
            <p style="margin-bottom:5px">Follow these steps to regenerate your shop thumbnails to match your settings.</p>
            <ol>
                <?php if(!wp_sir_regen_thumb_active()): ?>
                 <li>Install <a href="<?php echo admin_url('plugin-install.php?s=Regenerate+Thumbnails&tab=search&type=term')?>">Regenerate Thumbnails plugin</a>.</li>
                <?php endif; ?>
                <li>Navigate to 
                    <?php if(wp_sir_regen_thumb_active()): ?>
                        <a href="<?php echo admin_url()?>tools.php?page=regenerate-thumbnails">Tools > Regenerate Thumbnails</a>.</li>
                    <?php else: ?>
                        Tools > Regenerate Thumbnails.
                    <?php endif; ?>
                    </li>
                <li>Uncheck <b>Skip regenerating existing correctly sized thumbnails (faster)</b> option, then click on <b>Regenerate Thumbnails For The N Featured Images Only</b>:
               <p>
               <img src="<?php echo WP_SIR_URL ?>/images/regeneratethumbs.png" alt="" style="margin-bottom5px;max-width: 800px; border: 1px solid rgba(85, 85, 85, 0.3215686274509804);box-shadow: 1px 3px 8px -1px rgba(0, 0, 0, 0.1411764705882353);">
               </p>
                </li>
               
            </ol>
        </div>


    <?php endif; ?>

</div>