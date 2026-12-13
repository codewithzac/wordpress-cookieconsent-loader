<?php

class CCLOAD_Asset_Writer {
    // Callers supply fixed filenames only. Stage beside the target for atomic renames.
    public static function stage($path, $content) {
        $temp = $path . '.' . wp_generate_password(24, false) . '.tmp';
        $stream = @fopen($temp, 'xb');
        if (!$stream) {
            return false;
        }
        $written = fwrite($stream, $content);
        $closed = fclose($stream);
        if (!$closed || $written !== strlen($content)) {
            @unlink($temp);
            return false;
        }
        return $temp;
    }

    public static function save($path, $content) {
        $temp = self::stage($path, $content);
        if (!$temp) {
            return false;
        }
        if (!@rename($temp, $path)) {
            @unlink($temp);
            return false;
        }
        return true;
    }
}
