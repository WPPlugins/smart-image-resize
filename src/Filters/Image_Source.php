<?php

namespace WP_Smart_Image_Resize\Filters;

use Exception;

use WP_Smart_Image_Resize\Utilities\Request;
use WP_Smart_Image_Resize\Utilities\Env;
use WP_Smart_Image_Resize\Image_Filters\CreateWebP_Filter;
use WP_Smart_Image_Resize\Image_Manager;
use WP_Smart_Image_Resize\Image_Meta;

class Image_Source extends Base_Filter
{
    public function listen()
    {
        add_filter('post_thumbnail_size', [$this, 'force_woocommerce_thumbnail_size'], 10, 2);

    }

    public function force_woocommerce_thumbnail_size($size, $post_id)
    {

        if (!apply_filters('wp_sir_force_woocommerce_thumbnail_size', true)) {
            return $size;
        }

        $post_type = get_post_type($post_id);
        $is_product = $post_type && strpos($post_type, 'product') !== false;

        if ($is_product) {
            return 'woocommerce_thumbnail';
        }

        return $size;
    }


}
