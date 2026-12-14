<?php

return [
    'ephemeral' => env('EPHEMERAL_STORAGE', false),
    'video_mb' => (int) env('VIDEO_MAX_MB', 256),
    'ffmpeg' => env('FFMPEG_PATH'),
    'ffprobe' => env('FFPROBE_PATH'),
];
