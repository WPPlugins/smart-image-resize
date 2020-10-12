<?php

namespace WP_Smart_Image_Resize\Utilities;

class File
{
    public static function delete( $files )
    {
        if ( ! is_array( $files ) ) {
            $files = (array)$files;
        }

        foreach ( $files as $file ) {
            if ( file_exists( $file ) ) {
                @unlink( $file );
            }
        }
    }

}
