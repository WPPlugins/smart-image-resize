<?php
namespace WP_Smart_Image_Resize;

/**
 * Class WP_Smart_Image_Resize\Resize
 * @package WP_Smart_Image_Resize\Inc
 */

if (!defined('ABSPATH')) {
    exit;
}
if (!class_exists('\WP_Smart_Image_Resize\Resize')):
    class Resize extends WP_SIR
{
        /**
         * Register hooks.
         *
         * @return void
         */
        public function init()
    {
            add_filter('wp_generate_attachment_metadata', [$this, 'maybe_resize'], PHP_INT_MAX, 2);
            add_filter('wp_get_attachment_image_src', [$this, 'maybe_use_webp'], PHP_INT_MAX, 4);
            add_action('delete_attachment', [__CLASS__, 'maybe_delete_webp_images']);
            add_filter('woocommerce_image_sizes_to_resize','__return_empty_array');
            add_filter( 'jetpack_photon_skip_image', '__return_true');
        }

        /**
         * Proceed resize
         *
         * @param array $metadata
         * @param integer $attachment_id
         *
         * @return array
         */
        public function maybe_resize($metadata, $attachment_id)
    {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_reporting(E_ALL);
                ini_set("display_errors", 1);
            }

            if (
            !$this->is_enabled()
            || empty($metadata)
            || !wp_attachment_is_image($attachment_id)
            ) {
                return $metadata;
            }
            /* block-f */
            if(_wp_sir_is_quota_exceeded()){
                return $metadata;
            }
             /* #block-f */

            try {
                // WP upload dir.
                $upload_dir = wp_sir_get_upload_dir();

                // Retrieve uploaded image file path.
                $origin_image = pathinfo($metadata['file']);

                // Upload image size.
                $origin_width = $metadata['width'];
                $origin_height = $metadata['height'];

                // Concerned sizes.
                $sizes = apply_filters('wp_sir_sizes', wp_sir_get_settings()['sizes'], $attachment_id);

                $output = [];

                $image = $this->manager->make("$upload_dir/{$metadata['file']}");

                // Create the WebP copy of the original image if enabled.

                /* block-p */
/* #block-p */

                // Resize to the selected sizes.
                foreach ($sizes as $size_key) {
                    $size = wp_sir_get_size_dimensions($size_key);
                    $output_width = absint($size['width']);
                    $output_height = absint($size['height']);

                    if (min($output_height, $output_width) === 0) {
                            $output_height = $output_height === 0 ? $output_width: $output_height;
                            $output_width = $output_width === 0 ? $output_height: $output_width;
                    }
                    // Create instance of the original image.
                    $image = $this->manager->make("{$upload_dir}/{$metadata['file']}");

                    // Resize to the given size while preserving the aspect ration.
                    $image->resize($output_width, $output_height, function ($constraint) {
                        $constraint->aspectRatio();
                    });

                    // Resize the canvas to the given size.
                    $color = sanitize_hex_color(wp_sir_get_settings()['bg_color']);
                    if (empty($color)) {
                        $color = null; // transparent
                    }
                    $image->resizeCanvas($output_width, $output_height, 'center', false, $color);

                    // Ouput dirname.
                    $dirname = $origin_image['dirname'];

                    // Image filename without extension.
                    $filename = $origin_image['filename'];

                    // Original image' extension.
                    $extension = $origin_image['extension'];

                    $origin_ext = $extension;

                    // Convert to JPG if enabled.

                    /* block-p */
/* #block-p */

                    // Output filename (without extension)
                    $filename = "{$filename}-{$output_width}x{$output_height}";

                    // Append extension to filename.
                    $basename = "$filename.$extension";

                    // Save/override thumbnail.
                    $image = $image->save("{$upload_dir}/{$dirname}/{$basename}", 100 - absint(wp_sir_get_settings()['jpg_quality']));

                    // Add/replace thumbnail.
                    $output[$size_key] = [
                        'width' => $output_width,
                        'height' => $output_height,
                        'file' => $basename,
                        'mime-type' => $image->mime(),
                    ];

                    // Remove old thumbnail if the new thumbnail
                    // has different extension (in case of convert to JPG option is enabled).

                    /* block-p */
/* #block-p */

                    // Create the WebP copy of the thumbnail.

                    /* block-p */
/* #block-p */
                }

                $metadata['sizes'] = array_merge($metadata['sizes'], $output);
                _wp_sir_update_quota($attachment_id);
                return $metadata;

            } catch (Exception $e) {
                wp_send_json_error(['message' => "Smart Image Resize: {$e->getMessage()}"]);
            }
        }

        /**
         * Returns true if the resize functionality is enabled.
         * @return bool
         */
        private function is_enabled()
    {
            return wp_sir_get_settings()['enable'];
        }

        /**
         * Use WebP if enabled and supported by the browser.
         * Fallback to standard format.
         *
         * @param array|false $image
         * @param integer $attachment_id
         * @param string|array $size
         * @param bool $icon
         * @return array|false
         */
        public function maybe_use_webp($image, $attachment_id, $size, $icon)
    {

            // If WebP isn't enabled or supported, abort.
            if (!wp_sir_get_settings()['enable_webp'] || !wp_sir_is_webp_supported() || is_admin()) {
                return $image;
            }

            if (!$image) {
                return $image;
            }

            list($url) = $image;

            // Get generated sizes metadata.
            $metadata = wp_get_attachment_metadata($attachment_id);

            // If by change there is no metadata, abort.
            if (empty($metadata)) {
                return $image;
            }

            if (is_array($size)) {

                $intermediate_size = image_get_intermediate_size($attachment_id, $size);
                if (!$intermediate_size) {
                    return $image;
                }

                $_size = array_filter($metadata['sizes'], function ($file) use ($intermediate_size) {
                    return $intermediate_size['file'] === $file['file'];
                });

                if (empty($_size)) {
                    return $image;
                }

                $_size = array_keys($_size);
                $size = array_shift($_size);
            }
            if ($size === 'full') {
                $origin_file = pathinfo($metadata['file']);
                $webp_file = wp_sir_get_upload_dir("{$origin_file['dirname']}/{$origin_file['filename']}.webp");
                $this->create_webp_image_if_missing($webp_file, wp_sir_get_upload_dir($metadata['file']));
                $image[0] = str_replace($origin_file['extension'], 'webp', $url);
                return $image;
            } elseif (isset($metadata['sizes'][$size])) {

            // Extract the standard thumbnail filename (without extension).
            $filename = pathinfo($metadata['sizes'][$size]['file'], PATHINFO_FILENAME);

            // Get the attachment directory.
            $attachment_dir = dirname($metadata['file']);

            // Expected WebP thumbnail basename.
            $webp_file = wp_sir_get_upload_dir("$attachment_dir/$filename.webp");
            $this->create_webp_image_if_missing($webp_file, wp_sir_get_upload_dir("$attachment_dir/{$metadata['sizes'][$size]['file']}"));
            $url = str_replace(wp_basename($url), "$filename.webp", $url);
            $image[0] = $url;
        }

        return $image;
    }

    private function create_webp_image_if_missing($webp_file, $source_file)
    {
        if (file_exists($webp_file)) {
            return;
        }
        $image = $this->manager->make($source_file);
        $image->save($webp_file);
    }

    /**
     * Delete WebP linked to the given attachment.
     *
     * @param integer $attachment_id
     * @return void
     */
    public static function maybe_delete_webp_images($attachment_id)
    {

        if (!wp_attachment_is_image($attachment_id)) {
            return;
        }

        $metadata = wp_get_attachment_metadata($attachment_id);

        $origin_file = pathinfo($metadata['file']);

        foreach ($metadata['sizes'] as $size) {
            $filename = pathinfo($size['file'], PATHINFO_FILENAME);
            wp_delete_file(\wp_sir_get_upload_dir("{$origin_file['dirname']}/$filename.webp"));
        }

        wp_delete_file(\wp_sir_get_upload_dir("{$origin_file['dirname']}/{$origin_file['filename']}.webp"));

    }

   
}

endif;
