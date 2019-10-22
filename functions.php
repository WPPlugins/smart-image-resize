<?php

/**
 * Get plugin settings
 *
 * @return array
 */
if (!function_exists('wp_sir_get_settings')):
    function wp_sir_get_settings()
{
        $defaults = [
            'enable'=> 1,
            'bg_color' => null,
            'jpg_quality' => 10,
            'sizes' => array_keys(wp_sir_get_additional_sizes()),
            'jpg_convert'=> 0,
            'enable_webp'=> 0
        ];
         _wp_sir_set_compat_settings();  

       $settings =  wp_parse_args(get_option('wp_sir_settings'), $defaults);
        
       if(empty($settings['sizes'])){
           $settings['sizes'] = array_keys(wp_sir_get_additional_sizes());
       }

       return $settings; 
    }
endif;

 function _wp_sir_set_compat_settings(){

    $settings = get_option('wp_sir_settings') ?: [];
    if(!empty($settings)) return;

    $legacy_settings = get_option('ppsir_settings');
    if(empty($legacy_settings)) return;

    $settings['enable'] = isset($legacy_settings['enable']) && $legacy_settings['enable'] ? 1: 0;

    if(isset($legacy_settings['bg_color'])){
        $settings['bg_color'] =  $legacy_settings['bg_color'];
    }
    if(isset($legacy_settings['jpg_quality'])){
        $settings['jpg_quality'] = 100- absint($legacy_settings['jpg_quality']);
    }

    add_option('wp_sir_settings',$settings);
    delete_option('ppsir_settings');
}
/**
 * Get working images sizes
 *
 * @return array
 */
if (!function_exists('wp_sir_get_image_sizes')):
    function wp_sir_get_image_sizes()
{
       $custom_sizes = wp_get_additional_image_sizes();
        $sizes = [];
        foreach (get_intermediate_image_sizes() as $_size) {
            if (in_array($_size, array('thumbnail', 'medium', 'medium_large', 'large'))) {
                $sizes[$_size]['width'] = get_option("{$_size}_size_w");
                $sizes[$_size]['height'] = get_option("{$_size}_size_h");
                $sizes[$_size]['crop'] = (bool) get_option("{$_size}_crop");
            } elseif (isset($custom_sizes[$_size])) {
            $sizes[$_size] = array(
                'width' => $custom_sizes[$_size]['width'],
                'height' => $custom_sizes[$_size]['height'],
                'crop' => $custom_sizes[$_size]['crop'],
            );
        }
    }

    return $sizes;
}
endif;

if (!function_exists('wp_sir_get_size_dimensions')):
    function wp_sir_get_size_dimensions($size_key)
{
        foreach (wp_sir_get_image_sizes() as $key => $size) {
            if ($key === $size_key) {
                return $size;
            }
        }

        return null;
    }
endif;

/**
 * Get WP uploads directory path
 */
if (!function_exists('wp_sir_get_upload_dir')) {
    function wp_sir_get_upload_dir($file = "")
    {
        return wp_get_upload_dir()['basedir'] . ($file === "" ? '' : '/' . $file);
    }
}

/**
 * Get sizes except default ones.
 */
if (!function_exists('wp_sir_get_additional_sizes')):
    function wp_sir_get_additional_sizes()
{
      $sizes = wp_sir_get_image_sizes();
      $custom_sizes = [];
      foreach($sizes as $k => $size){
      if(!in_array($k, array('thumbnail', 'medium', 'medium_large', 'large', 'woocommerce_single', 'shop_single'))){
          $custom_sizes[$k] = $size;
      }
    }
      return $custom_sizes;
    }
endif;

if (!function_exists('wp_sir_webp_supported')) {
    function wp_sir_is_webp_supported()
    {
        return (!wp_is_mobile() && strpos($_SERVER['HTTP_ACCEPT'], 'image/webp') !== false);
    }
}

 function _wp_sir_update_quota($attachment_id)
{
    $attachments_count = get_option('wp_sir_processed_attachments') ?: [];
    if (isset($attachments_count[$attachment_id])) {
        ++$attachments_count[$attachment_id];
    } else {
        $attachments_count[$attachment_id] = 1;
    }
    update_option('wp_sir_processed_attachments', $attachments_count);

}

 function _wp_sir_is_quota_exceeded()
{
     $count_total  = _wp_sir_processed_quota();
    return $count_total > 150;
}

function _wp_sir_processed_quota(){
    $attachments_count = get_option('wp_sir_processed_attachments') ?: [];
   return  array_reduce($attachments_count, function($count, $cur){
        return $count + $cur;
    }, 0);
}

function _wp_sir_is_quota_exceeding_soon(){
    $count_total  = _wp_sir_processed_quota();
    return $count_total > 100 && $count_total < 150;
}