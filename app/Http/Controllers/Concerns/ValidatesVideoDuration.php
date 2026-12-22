<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Process;
use Illuminate\Validation\ValidationException;

trait ValidatesVideoDuration
{
    protected const MAX_VIDEO_DURATION_SECONDS = 1800;

    /** Reject videos longer than 30 minutes before saving them. */
    protected function assertVideoDuration(UploadedFile $file, string $field): void
    {
        $ffprobe = str_replace('ffmpeg', 'ffprobe', config('services.ffmpeg.binary', 'ffmpeg'));
        $probe = Process::timeout(30)->run([
            $ffprobe,
            '-v', 'error',
            '-show_entries', 'format=duration',
            '-of', 'default=noprint_wrappers=1:nokey=1',
            $file->getRealPath(),
        ]);

        $duration = (float) trim($probe->output());

        if (! $probe->successful() || $duration <= 0) {
            throw ValidationException::withMessages([
                $field => ['Video duration could not be verified. Please upload a valid video file.'],
            ]);
        }

        if ($duration > self::MAX_VIDEO_DURATION_SECONDS) {
            throw ValidationException::withMessages([
                $field => ['Video duration must be 30 minutes or less.'],
            ]);
        }
    }
}
