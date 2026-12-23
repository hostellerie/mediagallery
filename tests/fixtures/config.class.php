<?php
// Minimal Configuration API stand-in, used only by the standalone test.
class config
{
    public static function get_instance()
    {
        return new self();
    }

    public function get_config($group)
    {
        return array(
            'up_display_rows_enabled' => '0',
            'up_display_columns_enabled' => '0',
            'up_av_playback_enabled' => '1',
            'up_thumbnail_size_enabled' => '0',
        );
    }
}
