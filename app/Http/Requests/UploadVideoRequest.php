<?php

namespace App\Http\Requests;

use App\Support\Media;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UploadVideoRequest extends FormRequest
{
    public static function limits(): array
    {
        $file = ini_parse_quantity(ini_get('upload_max_filesize'));
        $post = ini_parse_quantity(ini_get('post_max_size'));
        $app = max(1, config('media.video_mb')) * 1024 * 1024;
        $max = min($app, $file > 0 ? $file : PHP_INT_MAX, $post > 0 ? $post : PHP_INT_MAX);

        return [
            'video' => $max,
            'thumbnail' => min($max, 5 * 1024 * 1024),
            'request' => max(0, $post),
        ];
    }

    public static function sizeMessage(): string
    {
        $limits = self::limits();
        $message = sprintf('Choose a video up to %g MB and a thumbnail up to %g MB.',
            $limits['video'] / 1048576, $limits['thumbnail'] / 1048576);
        if ($limits['request']) {
            $message .= sprintf(' The entire form must be under %g MB.', $limits['request'] / 1048576);
        }

        return $message;
    }

    public function rules(): array
    {
        $limits = self::limits();

        return [
            'channel_id' => ['sometimes', 'integer', Rule::in([$this->user()->channel_id])],
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:10000'],
            'tags' => ['nullable', 'string', 'max:500'],
            'category' => ['required', 'string', 'exists:categories,slug'],
            'visibility' => ['required', Rule::in(['public', 'unlisted', 'private'])],
            'video' => ['bail', 'required', 'file', 'max:'.intdiv($limits['video'], 1024),
                'extensions:mp4,webm,mov', 'mimetypes:video/mp4,video/webm,video/quicktime,video/x-m4v'],
            'thumbnail' => ['bail', ...Media::IMAGE, 'extensions:jpg,jpeg,png,webp'],
        ];
    }

    public function messages(): array
    {
        $size = self::sizeMessage();

        return [
            'channel_id.in' => 'Your active channel changed. Reload the form before uploading.',
            'video.uploaded' => 'The video upload failed. '.$size,
            'video.max' => $size,
            'thumbnail.uploaded' => 'The thumbnail upload failed. '.$size,
            'thumbnail.max' => $size,
            'video.extensions' => 'Select an MP4, WebM or MOV video.',
            'video.mimetypes' => 'The file must contain an MP4, WebM or MOV video.',
            'thumbnail.extensions' => 'Choose a JPG, PNG or WebP thumbnail.',
        ];
    }
}
