<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;
use Throwable;

class VideoProcessor
{
    private function executable(string $name): string
    {
        $binary = $name.(PHP_OS_FAMILY === 'Windows' ? '.exe' : '');
        $package = $name === 'ffmpeg' ? 'ffmpeg-static' : '@ffprobe-installer/*';

        return config('media.'.$name) ?: (glob(base_path("node_modules/$package/$binary"))[0] ?? $binary);
    }

    private function run(string $name, array $args, int $timeout): string
    {
        $process = new Process([$this->executable($name), '-v', 'error', '-protocol_whitelist', 'file', ...$args]);
        $process->setTimeout($timeout)->run();
        if (! $process->isSuccessful()) {
            if (in_array($process->getExitCode(), [127, 9009], true)) {
                throw new \RuntimeException("Missing $name executable.");
            }
            throw ValidationException::withMessages([
                'video' => 'This video could not be processed. Check that the file plays and try a valid MP4, WebM or MOV.',
            ]);
        }

        return $process->getOutput();
    }

    /** Create seekable media and a poster before the database publishes the video. */
    public function store(UploadedFile $source, ?UploadedFile $thumbnail): array
    {
        $disk = Storage::disk('public');
        $files = [];
        try {
            $webm = strtolower($source->getClientOriginalExtension()) === 'webm';
            $input = ['-f', $webm ? 'matroska' : 'mov', '-i', $source->getRealPath()];
            $probe = $this->run('ffprobe', [...$input, '-show_entries',
                'stream=codec_type,codec_name,width,height,pix_fmt,duration:format=duration', '-of', 'json'], 15);
            $metadata = json_decode($probe, true, flags: JSON_THROW_ON_ERROR);
            $streams = collect($metadata['streams'] ?? []);
            $video = $streams->firstWhere('codec_type', 'video');
            $audio = $streams->firstWhere('codec_type', 'audio');
            $duration = (float) ($metadata['format']['duration'] ?? $video['duration'] ?? 0);

            if (empty($video['width']) || empty($video['height']) || $duration <= 0 || ! is_finite($duration)) {
                throw ValidationException::withMessages(['video' => 'Select a readable video with a valid duration.']);
            }

            $copyWebm = $webm && in_array($video['codec_name'], ['vp8', 'vp9'], true)
                && (! $audio || in_array($audio['codec_name'], ['opus', 'vorbis'], true));
            $copyH264 = $video['codec_name'] === 'h264' && ($video['pix_fmt'] ?? '') === 'yuv420p';
            $encoding = $copyWebm || $copyH264 ? ['-c:v', 'copy'] : [
                '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '22', '-threads', '4',
                '-vf', 'pad=ceil(iw/2)*2:ceil(ih/2)*2', '-pix_fmt', 'yuv420p',
            ];
            $id = Str::uuid();
            $files['video_path'] = "videos/$id.".($copyWebm ? 'webm' : 'mp4');
            $disk->makeDirectory('videos');
            $disk->makeDirectory('thumbnails');
            $output = $disk->path($files['video_path']);

            $this->run('ffmpeg', ['-nostdin', ...$input, '-map', '0:v:0', '-map', '0:a:0?',
                '-map_metadata', '-1', ...$encoding, '-c:a',
                $copyWebm || ($audio['codec_name'] ?? '') === 'aac' ? 'copy' : 'aac',
                ...($copyWebm ? [] : ['-movflags', '+faststart']), $output], 180);

            if ($thumbnail) {
                $files['thumbnail_path'] = $thumbnail->store('thumbnails', 'public');
            } else {
                $files['thumbnail_path'] = "thumbnails/$id.jpg";
                $this->run('ffmpeg', ['-nostdin', '-i', $output, '-frames:v', '1',
                    '-vf', "scale='min(1280,iw)':-2", '-q:v', '3', $disk->path($files['thumbnail_path'])], 30);
            }
            foreach ($files as $path) {
                if (! $disk->exists($path) || ! $disk->size($path)) {
                    throw ValidationException::withMessages(['video' => 'The video or thumbnail could not be created.']);
                }
            }

            return $files + ['duration' => (int) ceil($duration), 'height' => $video['height']];
        } catch (Throwable $error) {
            $disk->delete(array_values($files));
            if ($error instanceof ProcessTimedOutException) {
                throw ValidationException::withMessages(['video' => 'Processing took too long. Try a shorter H.264 MP4.']);
            }
            throw $error;
        }
    }
}
