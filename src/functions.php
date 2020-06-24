<?php

use WP_Smart_Image_Resize\Helpers;

if ( ! function_exists( 'wp_sir_get_settings' ) ) {
    /**
     * Get plugin settings
     *
     * @return array
     */
    function wp_sir_get_settings()
    {
        $defaults = [
            'enable'      => 1,
            'bg_color'    => '#ffffff',
            'jpg_quality' => 5,
            'sizes'       => array_keys( wp_sir_get_additional_sizes() ),
            'jpg_convert' => 0,
            'enable_webp' => 0,
            'enable_trim' => 0,
        ];
        _wp_sir_set_compat_settings();

        $settings = wp_parse_args( get_option( 'wp_sir_settings' ), $defaults );

        if ( empty( $settings[ 'sizes' ] ) ) {
            $settings[ 'sizes' ] = array_keys( wp_sir_get_additional_sizes() );
        }

        /* block-p */
/* #block-p */


        return $settings;
    }
}

if ( ! function_exists( '_wp_sir_set_compat_settings' ) ) {

    /**
     * Backward compatibility with old versions settings.
     */
    function _wp_sir_set_compat_settings()
    {

        $settings = get_option( 'wp_sir_settings' ) ?: [];
        if ( ! empty( $settings ) ) {
            return;
        }

        $legacy_settings = get_option( 'ppsir_settings' );
        if ( empty( $legacy_settings ) ) {
            return;
        }

        $settings[ 'enable' ] = isset( $legacy_settings[ 'enable' ] )
                                && $legacy_settings[ 'enable' ]
            ? 1 : 0;

        if ( isset( $legacy_settings[ 'bg_color' ] ) ) {
            $settings[ 'bg_color' ] = $legacy_settings[ 'bg_color' ];
        }
        if ( isset( $legacy_settings[ 'jpg_quality' ] ) ) {
            $settings[ 'jpg_quality' ] = 100 - absint( $legacy_settings[ 'jpg_quality' ] );
        }

        add_option( 'wp_sir_settings', $settings );
        delete_option( 'ppsir_settings' );
    }
}


/**
 * Get working images sizes
 *
 * @return array
 */
if ( ! function_exists( 'wp_sir_get_image_sizes' ) ) :

    /**
     * Return registered sizes' data.
     *
     * @return array
     */
    function wp_sir_get_image_sizes()
    {
        $sizes = wp_get_additional_image_sizes();
        foreach ( [ 'thumbnail', 'medium', 'medium_large', 'large' ] as $name ) {
            $sizes[ $name ] = [
                'width'  => absint( get_option( "{$name}_size_w" ) ),
                'height' => absint( get_option( "{$name}_size_h" ) ),
            ];
        }

        foreach ( $sizes as $name => $data ) {
            if ( absint( $data[ 'width' ] ) === 0 ) {
                $sizes[ $name ][ 'width' ] = $sizes[ $name ][ 'height' ];
            } elseif ( absint( $data[ 'height' ] ) === 0 ) {
                $sizes[ $name ][ 'height' ] = $sizes[ $name ][ 'width' ];
            }
        }

        return $sizes;
    }
endif;

if ( ! function_exists( 'wp_sir_get_size_dimensions' ) ) :

    /**
     * Get a given size name width/height
     *
     * @param string $name
     *
     * @return array|null
     */
    function wp_sir_get_size_dimensions( $name )
    {
        $size = null;

        foreach ( wp_sir_get_image_sizes() as $n => $data ) {
            if ( $n === $name ) {
                $size = $data;
                break;
            }
        }

        if (
            ! $size || ! isset( $size[ 'width' ], $size[ 'height' ] )
            || min( $size[ 'width' ], $size[ 'height' ] ) === 0
        ) {
            return null;
        }

        return $size;
    }
endif;


if ( ! function_exists( 'wp_sir_get_upload_dir' ) ) {

    /**
     * Get WP uploads directory path
     *
     * @param string $file
     *
     * @return string
     */
    function wp_sir_get_upload_dir( $file = "" )
    {
        return wp_get_upload_dir()[ 'basedir' ] . ( $file === "" ? '' : '/' . $file );
    }
}


if ( ! function_exists( 'wp_sir_get_additional_sizes' ) ) :

    /**
     * Get sizes except default ones.
     *
     * @return array
     */
    function wp_sir_get_additional_sizes()
    {
        $sizes        = wp_sir_get_image_sizes();
        $custom_sizes = [];
        foreach ( $sizes as $k => $size ) {
            if ( ! in_array( $k, array(
                '1536x1536',
                '2048x2048',
            ) ) ) {
                $custom_sizes[ $k ] = $size;
            }
        }

        return $custom_sizes;
    }
endif;


if ( ! function_exists( 'wp_sir_webp_supported' ) ) {

    /**
     * Check if WebP format is supported by browser.
     *
     * @return bool
     */
    function wp_sir_is_webp_supported()
    {
        return ( ! wp_is_mobile() && isset( $_SERVER[ 'HTTP_ACCEPT' ] ) && strpos( $_SERVER[ 'HTTP_ACCEPT' ],
                'image/webp' ) !== false );
    }
}

if ( ! function_exists( 'wp_sir_update_quota' ) ) {
    function wp_sir_update_quota( $attachment_id )
    {
        $attachments_count = get_option( 'wp_sir_processed_attachments' )
            ? array_filter( (array)get_option( 'wp_sir_processed_attachments' ) )
            : [];
        if ( isset( $attachments_count[ $attachment_id ] ) ) {
            $attachments_count[ $attachment_id ]++;
        } else {
            $attachments_count[ $attachment_id ] = 1;
        }
        update_option( 'wp_sir_processed_attachments', $attachments_count );
    }
}

if ( ! function_exists( 'wp_sir_is_quota_exceeded' ) ) {
    function wp_sir_is_quota_exceeded()
    {
        $count_total = wp_sir_processed_quota();

        $value = $count_total > 150;

        /* block-f */
        /* block-p */
/* #block-p */

        /* #block-f */

        return $value;

    }
}

if ( ! function_exists( 'wp_sir_processed_quota' ) ) {

    /**
     * Update quota
     *
     */
    function wp_sir_processed_quota()
    {
        $attachments_count = get_option( 'wp_sir_processed_attachments' )
            ? array_filter( (array)get_option( 'wp_sir_processed_attachments' ) )
            : [];

        return array_reduce( $attachments_count, function ( $count, $cur ) {
            return $count + absint( $cur );
        }, 0 );
    }
}
if ( ! function_exists( 'wp_sir_is_quota_exceeding_soon' ) ) {

    /**
     * Returns true if the quota is exceeding soon
     *
     */
    function wp_sir_is_quota_exceeding_soon()
    {
        $count_total = wp_sir_processed_quota();

        return $count_total > 100 && $count_total < 150;
    }
}

function wp_sir_get_allowed_post_types( $attachment_id = null )
{
    return (array)apply_filters( 'wp_sir_resize_post_type', 'product', $attachment_id );
}

if ( ! function_exists( 'wp_sir_is_attached_to' ) ) {

    /**
     * Returns true if the given attachment is attached to the given post type.
     * OPTIMIZEME
     *
     * @param int $attachment_id
     * @param string|array|null $post_type
     *
     * @return bool
     */
    function wp_sir_is_attached_to( $attachment_id, $post_type = null )
    {
        global $wpdb;

        $attachment = get_post( $attachment_id );
        // Invalid attachment, abort.
        if ( empty( $attachment ) || is_wp_error( $attachment ) ) {
            return false;
        }

        // Get post type.
        if ( empty( $post_type ) ) {
            $post_type = wp_sir_get_allowed_post_types( $attachment_id );
        }

        $post_type_placeholder = Helpers::array_sql_placeholder( $post_type );

        $sql = "SELECT pm.post_id from {$wpdb->postmeta} pm
                JOIN {$wpdb->posts} p
                ON p.ID = pm.post_id
                WHERE pm.meta_key IN ('_thumbnail_id','_product_image_gallery')
                AND FIND_IN_SET(%d, pm.meta_value)
                AND p.post_type IN($post_type_placeholder)";

        // Attached posts.

        $post_ids = $wpdb->get_col( $wpdb->prepare( $sql, array_merge( [ $attachment_id ], $post_type ) ) );
        $post_ids = array_unique( array_filter( $post_ids ) );

        // Is given attachment attached to given post type.
        $processable_post_image = count( $post_ids ) > 0;

        if ( $processable_post_image ) {

            return apply_filters( 'wp_sir_is_attached_to', true, $attachment_id );
        }
        $processable_term_image = wp_sir_is_term_image( $attachment_id, wp_sir_get_allowed_taxonomies() );

        if ( $processable_term_image ) {

            return apply_filters( 'wp_sir_is_attached_to', true, $attachment_id );
        }

        return apply_filters( 'wp_sir_is_attached_to', false, $attachment_id );


    }

    function wp_sir_get_allowed_taxonomies()
    {
        return (array)apply_filters( 'wp_sir_allowed_taxonomies', 'product_cat' );
    }

    if ( ! function_exists( 'wp_sir_is_term_image' ) ) {
        function wp_sir_is_term_image( $attachment_id, $taxonomy = 'product_cat' )
        {

            if ( ! apply_filters( 'wp_sir_enable_category_image', false ) ) {
                return false;
            }

            $args = [
                'meta_query' => [
                    [
                        'key'   => 'thumbnail_id',
                        'value' => $attachment_id
                    ]
                ]
            ];

            $count = wp_count_terms( $taxonomy, $args );

            if ( empty( $count ) || is_wp_error( $count ) ) {
                return false;
            }

            return (int)$count > 0;
        }
    }
    function wp_sir_is_attachment_upload()
    {
        // TODO: Use screen `async-upload` instead.

        $upload_attachment = filter_input( INPUT_POST, 'action', FILTER_SANITIZE_STRING );

        return 'upload-attachment' === $upload_attachment || isset( $_POST[ 'post_id' ] );

    }

    function wp_sir_is_frontend_upload()
    {
        return apply_filters( 'wp_sir_doing_frontend_upload', _wp_sir_is_frontend_upload() );
    }


    function _wp_sir_is_frontend_upload()
    {
        // Upload request ?
        if ( ! wp_sir_is_attachment_upload() ) {

            return false;
        }

        // Dokan frontend upload?
        if ( wp_is_dokan_seller_upload() ) {
            return true;
        }

        // Can we process any upload through the frontend?
        if ( ! apply_filters( 'wp_sir_process_frontend_upload', false ) ) {
            return false;
        }

        $referer = wp_get_referer();

        if ( ! $referer ) {
            return false;
        }

        // Upload made through the frontend interface ?
        return strpos( $referer, '/wp-admin/' ) === false;

    }

    function wp_is_admin_screen()
    {

        // Front ajax request?
        if ( ( $referer = wp_get_referer() )
             && ( strpos( $referer, '/wp-admin/' ) === false ) // non-admin url.
             && wp_sir_doing_ajax() ) { // ajax request.
            return false;
        }

        // Admin interface?
        return is_admin();
    }

    if ( ! function_exists( 'wp_sir_doing_ajax' ) ) {

        function wp_sir_doing_ajax()
        {

            if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
                return true;
            }

            return defined( 'DOING_AJAX' ) && DOING_AJAX;
        }

    }
    function wp_is_dokan_seller_upload()
    {

        // The referer is need to make sure isn't uploaded through the admin interface.
        $referer = wp_get_referer();

        if ( ! $referer ) {
            return false;
        }
        // Not through the admin interface.
        if ( strpos( $referer, '/wp-admin/' ) ) {
            return false;
        }
        // If the current user is a seller
        // product image expected.

        $user_id = get_current_user_id();

        if ( function_exists( 'dokan_is_seller_enabled' )
             && dokan_is_seller_enabled( $user_id ) ) {
            return true;
        }

        return false;
    }

    if ( ! function_exists( 'dokan_is_seller_enabled' ) ) {
        function dokan_is_seller_enabled( $user_id )
        {
            return get_user_meta( $user_id, 'dokan_enable_selling', true ) === 'yes';
        }
    }

    /**
     * Determine whether image is uploaded through media libray.
     */
    function wp_sir_is_media_library_upload()
    {
        if ( ! apply_filters( 'wp_sir_process_media_library_upload', false ) ) {
            return false;
        }

        // Upload request?
        if ( ! wp_sir_is_attachment_upload() ) {
            return false;
        }

        // Through HTML uploader?
        if ( function_exists( 'get_current_screen' )
             && ( $screen = get_current_screen() )
             && $screen->id === 'media' ) {
            return true;
        }

        // Or through default uploader.
        $referer = wp_get_referer();

        if ( ! $referer ) {
            return false;
        }

        return strpos( $referer, '/media-new.php' );
    }

    function wp_sir_is_post_image_upload( $attachment_id )
    {
        if ( ! wp_sir_is_attachment_upload() ) {
            return false;
        }

        $allowed_post_types = wp_sir_get_allowed_post_types( $attachment_id );

        $post_type = false;

        if ( isset( $_REQUEST[ 'post_id' ] ) && ! empty( $_REQUEST[ 'post_id' ] ) ) {
            $post_type = get_post_type( $_REQUEST[ 'post_id' ] );
        }

        if ( ! $post_type ) {
            return false;
        }

        return in_array( $post_type, $allowed_post_types, true );
    }

    function _wp_sir_is_uploading_term_image( $taxonomy )
    {
        // Uploading through Media Library.
        if ( ! wp_sir_is_attachment_upload() ) {
            return false;
        }

        // Get Edit category page url.
        $referer = wp_get_referer();

        if ( ! $referer ) {
            return false;
        }

        $url_parts = wp_parse_args( wp_parse_url( $referer ), [
            'path'  => '',
            'query' => '',
        ] );


        if ( strpos( $url_parts[ 'path' ], 'edit-tags.php' ) === false && 
            strpos( $url_parts[ 'path' ], 'term.php' ) === false
        ) {
            return false;
        }

        wp_parse_str( $url_parts[ 'query' ], $params );

        $params = wp_parse_args( $params, [
            'taxonomy' => ''
        ] );

        return in_array( $params[ 'taxonomy' ], $taxonomy, true );
    }

    function wp_sir_is_term_image_upload( $taxonomies = null )
    {
        if ( ! apply_filters( 'wp_sir_enable_category_image', false ) ) {
            return false;
        }
        if ( is_null( $taxonomies ) ) {
            $taxonomies = wp_sir_get_allowed_taxonomies();
        }

        return apply_filters( 'wpsir_is_uploading_term_image', _wp_sir_is_uploading_term_image( (array)$taxonomies ),
            (array)$taxonomies );
    }

    function wpsir_get_original_image_path( $attachment_id )
    {
      
        return get_attached_file( $attachment_id );
    }

    if ( ! function_exists( 'wp_sir_is_imagick_installed' ) ) {

        /**
         * Return true if ImageMagick is installed on the server.
         */
        function wp_sir_is_imagick_installed()
        {
            return ( extension_loaded( 'imagick' ) && class_exists( 'Imagick' ) );
        }
    }

    if ( ! function_exists( 'wp_sir_is_webp_installed' ) ) {
        /**
         * Return true if WebP is installed on the server.
         * @return bool
         */
        function wp_sir_is_webp_installed()
        {
            return function_exists( 'imagewebp' );
        }
    }

    if ( ! function_exists( 'wp_sir_regen_thumb_active' ) ) {
        function wp_sir_regen_thumb_active()
        {
            return in_array( 'regenerate-thumbnails/regenerate-thumbnails.php',
                apply_filters( 'active_plugins', get_option( 'active_plugins' ) ) );
        }
    }
}

function wp_sir_get_regeneratable_images()
{
    global $wpdb;

    $allowed_post_types = wp_sir_get_allowed_post_types();

    if ( empty( $allowed_post_types ) ) {
        return [];
    }

    $post_type_placeholder = Helpers::array_sql_placeholder( $allowed_post_types );

    $sql = "SELECT pm.meta_value FROM $wpdb->posts p 
            LEFT JOIN $wpdb->postmeta pm 
            ON pm.post_id = p.ID 
            WHERE p.post_type IN ($post_type_placeholder)
            AND ( pm.meta_key = '_thumbnail_id' OR pm.meta_key = '_product_image_gallery' )";

    $attachment_ids = $wpdb->get_col( $wpdb->prepare( $sql, $allowed_post_types ) );

    $regeneratable_attachment_ids = [];

    foreach ( $attachment_ids as $id ) {
        $regeneratable_attachment_ids = array_merge( $regeneratable_attachment_ids, explode( ',', $id ) );
    }

    return array_unique( array_map( 'intval', $regeneratable_attachment_ids ) );

}

