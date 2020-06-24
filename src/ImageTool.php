<?php

namespace WP_Smart_Image_Resize;

use \Exception;
use \Intervention\Image\ImageManager;

/*
 * Class WP_Smart_Image_Resize\ImageTool
 *
 * @package WP_Smart_Image_Resize\Inc
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( '\WP_Smart_Image_Resize\ImageTool' ) ) :

    final  class ImageTool
    {
        /**
         * @var \WP_Smart_Image_Resize\ImageTool $instance
         */
        protected static $instance = null;

        /**
         * @var \Intervention\Image\ImageManager
         */
        protected $manager;

        /**
         * @return \WP_Smart_Image_Resize\ImageTool
         */
        public static function get_instance()
        {
            if ( is_null( static::$instance ) ) {
                static::$instance = new ImageTool;
            }

            return static::$instance;
        }

        public function __construct()
        {
            $config = [ 'driver' => apply_filters( 'wp_sir_driver', 'gd' ) ];

            $this->manager = new ImageManager( $config );
        }

        /**
         * Register hooks.
         */
        public function init()
        {
            // Do magic.
            add_filter( 'wp_generate_attachment_metadata', [ $this, 'manipulate_image' ],
                apply_filters( 'wp_sir_priority', 9 ),
                2 );

            // Force unfiltered metadata.
            add_filter( 'wp_get_attachment_metadata', [ $this, 'force_original_metadata' ], PHP_INT_MAX - 1, 2 );

            // Strip out old thumbnails.
            add_filter( 'wp_get_attachment_metadata', [ $this, 'strip_old_thumbnails' ], PHP_INT_MAX, 2 );

            // Load WEBP images if supported/enabled.
            add_filter( 'wp_get_attachment_image_src', [ $this, 'load_webp' ], PHP_INT_MAX, 4 );

            // Handle srcset metadata when WEBP is enabled/supported.
            add_filter( 'wp_calculate_image_srcset_meta', [ $this, 'set_srcset_for_webp' ], PHP_INT_MAX, 4 );

            // Delete WEBP images on attachment deletion.
            add_action( 'delete_attachment', [ __CLASS__, 'delete_webp_images' ] );

            // Prevent WooCommerce from resizeing images on the fly.
            add_filter( 'woocommerce_image_sizes_to_resize', '__return_empty_array' );

            // Handle Jetpack compatibility
            add_filter( 'jetpack_photon_skip_image', '__return_true' );

            add_filter( 'jetpack_photon_override_image_downsize', [ $this, 'jetpack_photon_override_image_downsize' ],
                19, 2 );

            // Hook into WC regenerate tool to add user selected sizes.           
            add_filter( 'woocommerce_regenerate_images_intermediate_image_sizes', [
                $this,
                'set_images_to_process_in_background'
            ] );

            add_filter( 'wp_sir_resize_post_type', [ $this, 'add_product_variation_posttype' ], PHP_INT_MAX );

            // Handle Smush compatibility
            $this->enable_smush_compatibility();
            // Force woocommerce single on single product page.
            add_filter( 'woocommerce_gallery_image_size', [ $this, 'force_woocommerce_single' ], PHP_INT_MAX );

            add_filter( 'wp', [ $this, 'maybe_clear_cache' ] );
        }

        /**
         * @deprecated 1.3.9
         */
        function enable_smush_compatibility()
        {
            if ( ! apply_filters( 'wp_sir_enable_smush_compatibility', false ) ) {
                return;
            }

            try {
                if ( ! class_exists( '\Smush\WP_Smush' ) ) {
                    return;
                }

                remove_action( 'wp_async_wp_generate_attachment_metadata',
                    [ \Smush\WP_Smush::get_instance()->core()->mod->smush, 'wp_smush_handle_async' ] );

            } catch ( Exception $e ) {
            }
        }


        /**
         * Add user selected sizes to WooCommerce regenerate tool.
         *
         * @hook woocommerce_regenerate_images_intermediate_image_sizes
         *
         * @param array $sizes
         *
         * @return array
         */
        function set_images_to_process_in_background( $sizes )
        {

            $allowed_sizes = apply_filters( 'wp_sir_sizes', wp_sir_get_settings()[ 'sizes' ] );

            return array_merge( $sizes, $allowed_sizes );
        }

        /**
         * Force woocommerce_single size on single product page.
         *
         * @hook woocommerce_gallery_image_size
         *
         * @param string $size
         *
         * @return string
         */
        function force_woocommerce_single( $size )
        {

            if ( ! apply_filters( 'wp_sir_force_woocommerce_single', true ) ) {
                return $size;
            }

            $selected_sizes = apply_filters( 'wp_sir_sizes', wp_sir_get_settings()[ 'sizes' ] );

            $woocommerce_single_selected = count(
                                               array_intersect(
                                                   [ 'woocommerce_single', 'shop_single' ],
                                                   $selected_sizes
                                               )
                                           ) === 2;

            if ( ! $woocommerce_single_selected ) {
                return $size;
            }

            return 'woocommerce_single';
        }


        /**
         * Prevent jetpack from overwriting adjusted images.
         *
         * @param bool $return
         * @param array $image
         *
         * @return bool
         */
        function jetpack_photon_override_image_downsize( $return, $image )
        {
            return true;
        }

        /**
         * Automatically add `product_variation` post type when `product` exists.
         *
         * @param string $post_type
         *
         * @return string|array
         */
        function add_product_variation_posttype( $post_type )
        {
            $post_type = (array)$post_type;

            if ( in_array( 'product', $post_type, true ) ) {

                $post_type[] = 'product_variation';

            }

            return $post_type;

        }

        /**
         * Filter regeneratable images.
         *
         * @param array $args
         * @param \WP_REST_Request $request
         *
         * @return array
         */
        function filter_regeneratable_images( $args, $request )
        {
            if ( ! apply_filters( 'wpsir_filter_regeneratable_images', false ) ) {
                return $args;
            }
            try {

                if ( ! $request->get_param( 'is_regeneratable' ) ) {
                    return $args;
                }

                if ( ! $this->is_resize_canvas_enabled() ) {
                    return $args;
                }

                if ( count( $regeneratable_attachment_ids = wp_sir_get_regeneratable_images() ) === 0 ) {
                    $regeneratable_attachment_ids = [ -1 ];
                }

                $args[ 'post__in' ] = empty( $args[ 'post__in' ] )

                    ? $regeneratable_attachment_ids

                    : array_merge( (array)$args[ 'post__in' ], $regeneratable_attachment_ids );

            } catch ( Exception $e ) {
            }

            return $args;
        }

        /**
         * Prevent optimization plugins (e.g Jetpack)
         * from regenerating thumbnails on the fly.
         *
         * @param array $metadata
         * @param int $attachment_id
         *
         * @return array
         */
        function force_original_metadata( $metadata, $attachment_id )
        {
            if ( ! apply_filters( 'wp_sir_force_original_metadata', false ) ) {
                return $metadata;
            }

            if ( ! $this->is_regeneratable( $attachment_id, $metadata ) ) {
                return $metadata;
            }

            // Get unfiltered metadata.
            $original_metadata = wp_get_attachment_metadata( $attachment_id, true );

            return ! empty( $original_metadata ) ? $original_metadata : $metadata;
        }


        /**
         * Remove *_old_* sizes.
         *
         * @param array $metadata
         * @param int $attachment_id
         *
         * @return array
         */
        function strip_old_thumbnails( $metadata, $attachment_id )
        {
            if ( wp_is_admin_screen() ) {
                return $metadata;
            }

            if ( ! apply_filters( 'wp_sir_strip_old_thumbnails', false ) ) {
                return $metadata;
            }

            if ( ! $this->is_resize_canvas_enabled() ) {
                return $metadata;
            }

            if ( ! wp_attachment_is_image( $attachment_id ) ) {
                return $metadata;
            }

            if ( ! isset( $metadata[ 'sizes' ] ) || empty( $metadata[ 'sizes' ] ) ) {
                return $metadata;
            }

            try {
                foreach ( array_keys( $metadata[ 'sizes' ] ) as $size ) {
                    if ( strpos( $size, '_old_' ) ) {
                        unset( $metadata[ 'sizes' ][ $size ] );
                    }
                }
            } catch ( Exception $e ) {
            }

            return $metadata;

        }

        /**
         * Check whether the given attachment is an image, the plugin
         * is enabled, and the given metadata isn't empty.
         *
         * @param array $metadata
         * @param int $attachment_id
         *
         * @return bool
         */
        function is_regeneratable( $attachment_id, $metadata )
        {
            if ( ! $this->is_resize_canvas_enabled() ) {
                return false;
            }
            if ( ! wp_attachment_is_image( $attachment_id ) ) {
                return false;
            }

            if ( empty( $metadata ) ) {
                $metadata = wp_get_attachment_metadata( $attachment_id );
            }

            if ( empty( $metadata ) ) {
                return false;
            }

            if ( wp_sir_is_post_image_upload( $attachment_id ) ) {
                return true;
            }

            // Maybe process category image
            if ( wp_sir_is_term_image_upload() ) {
                return true;
            }

            // e.g. Dokan
            if ( wp_sir_is_frontend_upload() ) {
                return true;
            }

            // Maybe process images uploaded through Media Library.
            if ( wp_sir_is_media_library_upload() ) {
                return true;
            }

            return wp_sir_is_attached_to( $attachment_id );
        }


        /**
         * Proceed resize.
         *
         * @param array $metadata
         * @param int $attachment_id
         *
         * @return array
         */
        public function manipulate_image( $metadata, $attachment_id )
        {

            try {

                if ( ! $this->is_regeneratable( $attachment_id, $metadata ) ) {
                    return $metadata;
                }

                /* block-f */
                if ( wp_sir_is_quota_exceeded() ) {
                    return $metadata;
                }
                /* #block-f */

                $original_image_path = wpsir_get_original_image_path( $attachment_id );

                // Original image exists?
                if ( ! is_readable( $original_image_path ) ) {
                    return $metadata;
                }

                $original_image_object = $this->manager->make( $original_image_path );

                /**
                 * Remove whitespace.
                 */
                $this->trim_whitespace( $original_image_object );

                /* block-p */
/* #block-p */

                /*
                 * Resize to the selected sizes.
                 */

                $selected_sizes = $this->get_selected_sizes( $attachment_id );
                $new_sizes      = [];
                foreach ( $selected_sizes as $size_key => $size_data ) {
                    $image               = clone $original_image_object;
                    $dest_thumbnail_path = $this->get_dest_thumbnail_path( $image, $size_data );

                    /*
                     Resize to a given size while preserving the aspect-ratio.
                     */

                    $image->resize( $size_data[ 'width' ], $size_data[ 'height' ], function (
                        $constraint
                    ) {
                        $constraint->aspectRatio();
                    } );

                    /*
                     Create a canvas that will hold the image.
                    */
                    $canvas = $this->manager->canvas(
                        $size_data[ 'width' ],
                        $size_data[ 'height' ],
                        $this->get_canvas_color() );

                    /*
                    Add the image to the canvas.
                    */
                    $canvas->insert( $image, 'center' );

                    /*
                     * Clean up old thumbnails.
                     */
                    $this->delete_old_thumbnail( $metadata, $size_key );

                    $new_size = [
                        'width'  => $size_data[ 'width' ],
                        'height' => $size_data[ 'height' ]
                    ];

                    /*
                     * Maybe convert to JPG.
                     */
                    if ( $this->can_convert_to_jpg( $image ) ) {
                        $jpg_image_object   = clone $canvas;
                        $jpg_thumbnail_path = Helpers::replace_file_extension( $dest_thumbnail_path, 'jpg' );
                        $jpg_image_object->save( $jpg_thumbnail_path, $this->getQuality() );

                        $new_size = array_merge( $new_size, [
                            'file'      => $jpg_image_object->basename,
                            'mime-type' => $jpg_image_object->mime()
                        ] );

                    } else {
                        $canvas->save( apply_filters( 'wp_sir_thumbnail_save_path', $dest_thumbnail_path, $size_key,
                            $attachment_id ) );
                        $new_size = array_merge( $new_size, [
                            'file'      => $canvas->basename,
                            'mime-type' => $canvas->mime()
                        ] );

                    }

                    $new_sizes[ $size_key ] = $new_size;

                    /* block-p */
/* #block-p */
                }

                $metadata[ 'sizes' ] = array_merge( $metadata[ 'sizes' ], $new_sizes );

                /* block-f */
                wp_sir_update_quota( $attachment_id );
                /* #block-f */

                $this->clear_cache_later();

                return $metadata;
            } catch ( Exception $e ) {
                wp_send_json_error( [
                    'message' => "Smart Image Resize: {$e->getMessage()}",
                ] );
            }
        }

        /**
         * Force scaled image to speed thumbnails regeneration.
         */
        function force_scaled_original_image( $original_path, $attachment_id )
        {
            // TODO: check if regenerate thumbnails request

            $regenerate_thumbnails_plugin = false;

            if ( ! $regenerate_thumbnails_plugin ) {
                return $original_path;
            }

            $scaled_path = get_attached_file( $attachment_id );

            if ( ! is_readable( $scaled_path ) ) {
                return $original_path;
            }

            return $scaled_path;
        }

        function clear_cache_later()
        {
            if ( ! apply_filters( 'wp_sir_clear_cache', false ) ) {
                return;
            }
            set_transient( 'wp_sir_clear_cache', 1, MONTH_IN_SECONDS );
        }

        function maybe_clear_cache()
        {
            try {
                if ( ! apply_filters( 'wp_sir_clear_cache', false ) ) {
                    return;
                }

                if ( ! get_transient( 'wp_sir_clear_cache' ) ) {
                    return;
                }

                // WP Rocket.
                if ( function_exists( 'rocket_clean_domain' ) ) {
                    rocket_clean_domain();
                }

                // W3 Total Cache.
                if ( function_exists( 'w3tc_flush_all' ) ) {
                    w3tc_flush_all();
                }
                // WP Optimize
                if ( function_exists( 'wpo_cache_flush' ) ) {
                    wpo_cache_flush();
                }

                // LiteSpeed Cache.
                if ( class_exists( '\LiteSpeed_Cache_Purge' )
                     && method_exists( '\LiteSpeed_Cache_Purge', 'purge_all' )
                     && is_callable( [ '\LiteSpeed_Cache_Purge', 'purge_all' ] )
                ) {
                    \LiteSpeed_Cache_Purge::purge_all();
                }

                // WP Fastest Cache.
                if ( class_exists( '\WpFastestCache' )
                     && method_exists( '\WpFastestCache', 'deleteCache' )
                     && is_callable( [ '\WpFastestCache', 'deleteCache' ] )
                ) {
                    ( new \WpFastestCache() )->deleteCache();
                }

                wp_cache_flush();

                delete_transient( 'wp_sir_clear_cache' );

            } catch ( Exception $e ) {
            }
        }

        /**
         * Return true if we can convert to JPG.
         *
         * @param \Intervention\Image\Image $image
         *
         * @return bool
         */
        function can_convert_to_jpg( $image )
        {
            return $this->is_jpg_conversion_enabled() && ! Helpers::isJPG( $image->extension );
        }

        /**
         * Returns quality setting.
         * @return int
         */
        function getQuality()
        {
            return 100 - absint( wp_sir_get_settings()[ 'jpg_quality' ] );
        }

        /**
         * Return sizes to resize.
         *
         * @param $attachmentId
         *
         * @return array
         */
        function get_selected_sizes( $attachmentId )
        {
            $sizesKeys = apply_filters(
                'wp_sir_sizes',
                wp_sir_get_settings()[ 'sizes' ],
                $attachmentId
            );

            $sizes = [];

            foreach ( $sizesKeys as $sizeKey ) {
                $sizes[ $sizeKey ] = wp_sir_get_size_dimensions( $sizeKey );
            };

            return array_filter( $sizes );
        }

        /**
         * Return canvas color.
         * @return string|null
         */
        function get_canvas_color()
        {
            return sanitize_hex_color( wp_sir_get_settings()[ 'bg_color' ] ) ?: null;
        }

        /**
         * Match src.
         *
         * @param array $metadata
         * @param array $imageArr
         * @param string $imageSrc
         * @param int $attachmentId
         *
         * @return array
         */
        function set_srcset_for_webp( $metadata, $imageArr, $imageSrc, $attachmentId )
        {
            try {

                // WebP isn't enabled/supported.
                if ( ! $this->can_load_webp( $attachmentId ) ) {
                    return $metadata;
                }

                // No meta.
                if ( empty( $metadata ) ) {
                    return $metadata;
                }

                $imageInfo = pathinfo( $metadata[ 'file' ] );

                foreach ( $metadata[ 'sizes' ] as $sizeName => $sizeData ) {
                    $thumbInfo     = pathinfo( $sizeData[ 'file' ] );
                    $thumbBasePath = wp_sir_get_upload_dir( "{$imageInfo['dirname']}/{$thumbInfo['filename']}.webp" );
                    if ( is_readable( $thumbBasePath ) ) {
                        $metadata[ 'sizes' ][ $sizeName ][ 'file' ] = $thumbInfo[ 'filename' ] . '.webp';
                    }
                }

                $webPBasePath = wp_sir_get_upload_dir( $imageInfo[ 'dirname' ] . '/' . $imageInfo[ 'filename' ] . '.webp' );

                if ( is_readable( $webPBasePath ) ) {
                    $metadata[ 'file' ] = $imageInfo[ 'dirname' ] . '/' . $imageInfo[ 'filename' ] . '.webp';
                }

                return $metadata;

            } catch ( Exception $e ) {
                return $metadata;
            }
        }

        /**
         * @param \Intervention\Image\Image $image
         *
         * @param string $extension
         * @param array $size
         *
         * @return string
         */
        function get_dest_thumbnail_path( $image, $size, $extension = null )
        {
            $dirname = dirname( $image->basePath() );

            $extension = is_null( $extension ) ? $image->extension : $extension;

            return sprintf( '%s/%s-%dx%d.%s',
                $dirname,
                $image->filename,
                $size[ 'width' ],
                $size[ 'height' ],
                $extension );
        }

        /**
         *
         * Remove old thumbnail to clean up Media Library.
         *
         * @param array $metadata
         * @param string $size_key
         *
         * @return void
         *
         */
        function delete_old_thumbnail( $metadata, $size_key )
        {
            if ( ! isset( $metadata[ 'sizes' ][ $size_key ] ) ) {
                return;
            }

            $sub_dir = dirname( $metadata[ 'file' ] );

            $image_path = implode( DIRECTORY_SEPARATOR,
                [
                    wp_get_upload_dir()[ 'basedir' ],
                    $sub_dir,
                    $metadata[ 'sizes' ][ $size_key ][ 'file' ]
                ] );


            if ( file_exists( $image_path ) ) {
                @unlink( $image_path );
            }
        }

        /**
         * @return bool
         */
        public function is_jpg_conversion_enabled()
        {
            return wp_sir_get_settings()[ 'jpg_convert' ];
        }

        /**
         * @param int $attachment_id
         * @param string|null $post_type
         *
         * @return bool
         */


        /**
         * Returns true if the resize functionality is enabled.
         *
         * @return bool
         */
        private function is_resize_canvas_enabled()
        {
            return wp_sir_get_settings()[ 'enable' ];
        }

        /**
         * Use WebP if enabled and supported by the browser.
         * Fallback to standard format.
         *
         * @param array|false $image
         * @param int $attachment_id
         * @param string|array $size
         * @param bool $icon
         *
         * @return array|false
         */
        public function load_webp( $image, $attachment_id, $size, $icon )
        {
            if ( ! $this->can_load_webp( $attachment_id ) || ! $image ) {
                return $image;
            }

            list( $url ) = $image;

            // Get generated sizes metadata.
            $metadata = wp_get_attachment_metadata( $attachment_id );

            // If by change there is no metadata, abort.
            if ( empty( $metadata ) ) {
                return $image;
            }

            if ( is_array( $size ) ) {
                $intermediate_size = image_get_intermediate_size(
                    $attachment_id,
                    $size
                );

                if ( ! $intermediate_size ) {
                    return $image;
                }

                $_size = array_filter( $metadata[ 'sizes' ], function ( $file ) use (
                    $intermediate_size
                ) {
                    return $intermediate_size[ 'file' ] === $file[ 'file' ];
                } );

                if ( empty( $_size ) ) {
                    return $image;
                }

                $_size = array_keys( $_size );
                $size  = array_shift( $_size );
            }

            if ( 'full' === $size ) {
                $origin_file = pathinfo( $metadata[ 'file' ] );

                $webPImageBasePath = wp_sir_get_upload_dir(
                    "{$origin_file['dirname']}/{$origin_file['filename']}.webp"
                );

                $this->maybe_create_webp_image(
                    $attachment_id,
                    $webPImageBasePath,
                    wp_sir_get_upload_dir( $metadata[ 'file' ] )
                );
                if ( ! file_exists( $webPImageBasePath ) ) {
                    return $image;
                }
                $image[ 0 ] = str_replace(
                    $origin_file[ 'extension' ],
                    'webp',
                    $url
                );

                return $image;
            } elseif ( isset( $metadata[ 'sizes' ][ $size ] ) ) {
                $filename       = pathinfo( $metadata[ 'sizes' ][ $size ][ 'file' ], PATHINFO_FILENAME );
                $attachment_dir = dirname( $metadata[ 'file' ] );

                // Expected WebP thumbnail basename.
                $webPImageBasePath = wp_sir_get_upload_dir( "$attachment_dir/$filename.webp" );
                $this->maybe_create_webp_image(
                    $attachment_id,
                    $webPImageBasePath,
                    wp_sir_get_upload_dir(
                        "$attachment_dir/{$metadata['sizes'][$size]['file']}"
                    )
                );

                if ( ! file_exists( $webPImageBasePath ) ) {
                    return $image;
                }

                $url        = str_replace( basename( $url ), "$filename.webp", $url );
                $image[ 0 ] = $url;
            }

            return $image;
        }

        /**
         * Determine whether to load WebP images.
         *
         * @param int $attachment_id
         *
         * @return bool
         */
        public function can_load_webp( $attachment_id )
        {
            return apply_filters( 'wp_sir_load_webp', $this->_can_load_webp( $attachment_id ) );
        }

        function _can_load_webp( $attachment_id )
        {

            if ( wp_is_admin_screen() ) {
                return false;
            }

            if ( ! wp_sir_get_settings()[ 'enable_webp' ] ) {
                return false;
            }

            return wp_sir_is_webp_supported();

        }

        /**
         * Generate WebP format image if it doesn't exist.
         *
         * @param int $attachment_id
         * @param string $webp_file
         * @param string $source_file
         *
         * @return void
         */
        private function maybe_create_webp_image( $attachment_id, $webp_file, $source_file )
        {
            if ( is_readable( $webp_file ) || ! function_exists( 'imagewebp' ) ) {
                return;
            }
            try {
                if ( ! wp_sir_is_attached_to( $attachment_id ) ) {
                    return;
                }
                @$image = $this->manager->make( $source_file );
                @$image->save( $webp_file );
            } catch ( Exception $e ) {
                return;
            }
        }

        /**
         * Delete WebP linked to the given attachment.
         *
         * @param int $attachment_id
         */
        public static function delete_webp_images( $attachment_id )
        {
            if ( ! wp_attachment_is_image( $attachment_id ) ) {
                return;
            }

            $metadata = wp_get_attachment_metadata( $attachment_id );

            $origin_file = pathinfo( $metadata[ 'file' ] );

            // Delete WebP thumbnails.
            foreach ( $metadata[ 'sizes' ] as $size ) {
                $filename = pathinfo( $size[ 'file' ], PATHINFO_FILENAME );
                wp_delete_file( wp_sir_get_upload_dir( "{$origin_file['dirname']}/$filename.webp" ) );
            }

            // Delete original WebP image.
            $basePath = "{$origin_file['dirname']}/{$origin_file['filename']}.webp";
            wp_delete_file( wp_sir_get_upload_dir( $basePath ) );
        }

        /**
         * Returns true if WebP is enabled by user
         * and installed on the server.
         *
         * @return bool
         */
        function is_webp_enabled()
        {
            return wp_sir_get_settings()[ 'enable_webp' ] && function_exists( 'imagewebp' );
        }

        /**
         * Return true if whitespace trimming is enabled.
         *
         * @return bool
         */
        function is_trim_enabled()
        {
            return wp_sir_get_settings()[ 'enable_trim' ];
        }

        /**
         * Remove empty white and gray background from the given image
         *
         * @param \Intervention\Image\Image $image
         *
         * @return void
         */
        function trim_whitespace( &$image )
        {
            if ( ! $this->is_trim_enabled() ) {
                return;
            }

            try {
                $image->trim(
                    apply_filters( 'wp_sir_trim_base', null ),
                    apply_filters( 'wp_sir_trim_away', null ),
                    apply_filters( 'wp_sir_trim_tolerance', 5 ),
                    apply_filters( 'wp_sir_trim_feather', 3 )
                );
            } catch ( Exception $e ) {
                // Abort silently.
            }
        }
    }

endif;
