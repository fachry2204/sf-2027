<?php

namespace Tests\Feature\V2;

use App\V2\Domains\Aggregator\Services\ReleaseService;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/** The short (TikTok) reference may be at most 59 seconds. */
class TrimmedAudioLimitTest extends TestCase
{
    private function errorsFor(float $seconds): array
    {
        $name = 'limit-test-' . uniqid();
        $path = storage_path('app/temp/' . $name);
        @mkdir(dirname($path), 0777, true);
        // 16-bit mono at 8 kHz keeps a minute under 1 MB.
        $data = (int) round($seconds * 16000);
        file_put_contents($path, 'RIFF' . pack('V', 36 + $data) . 'WAVEfmt ' . pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16)
            . 'data' . pack('V', $data) . str_repeat("\0", $data));

        $validator = Validator::make([], []);
        app(ReleaseService::class)->audioErrors(['trimmedAudio' => ['temp' => $name]], $validator, 0);
        unlink($path);

        return $validator->errors()->get('tracks.0.trimmedAudio');
    }

    public function test_59_seconds_is_accepted(): void
    {
        $this->assertSame([], $this->errorsFor(59));
    }

    public function test_anything_longer_is_rejected(): void
    {
        $this->assertNotEmpty($this->errorsFor(59.5));
    }
}
