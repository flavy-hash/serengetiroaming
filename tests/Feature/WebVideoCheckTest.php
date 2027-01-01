<?php

namespace Tests\Feature;

use App\Filament\Pages\ManageHomePage;
use App\Models\HomePage;
use App\Models\User;
use App\Support\WebVideo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * A home page video that would stall (index at the end, or too high a data rate) is refused when
 * uploaded, with an explanation, instead of making the hero stutter for visitors.
 */
class WebVideoCheckTest extends TestCase
{
    use RefreshDatabase;

    /** A tiny MP4 skeleton: ftyp + (moov, mdat) in the given order, lasting $seconds. */
    private function mp4(bool $fastStart, int $dataBytes, int $seconds = 20): string
    {
        $atom = fn (string $type, string $body) => pack('N', strlen($body) + 8).$type.$body;
        // mvhd version 0: flags(3) + created(4) + modified(4) + timescale(4) + duration(4) + rest
        $mvhd = $atom('mvhd', "\0\0\0\0".pack('N', 0).pack('N', 0).pack('N', 1000).pack('N', $seconds * 1000).str_repeat("\0", 80));
        $moov = $atom('moov', $mvhd);
        $mdat = $atom('mdat', str_repeat("\x11", $dataBytes));
        $ftyp = $atom('ftyp', 'isom'.pack('N', 512).'isomiso2avc1mp41');

        return $ftyp.($fastStart ? $moov.$mdat : $mdat.$moov);
    }

    private function check(string $bytes): array
    {
        $stream = fopen('php://memory', 'r+b');
        fwrite($stream, $bytes);

        return WebVideo::inspect($stream, strlen($bytes));
    }

    public function test_it_reads_fast_start_duration_and_data_rate(): void
    {
        $good = $this->check($this->mp4(true, 2_500_000));
        $this->assertTrue($good['fast_start']);
        $this->assertEqualsWithDelta(20.0, $good['duration'], 0.01);
        $this->assertEqualsWithDelta(1_000_000, $good['bitrate'], 5_000); // 2.5 MB over 20 s ≈ 1 Mbit/s

        $this->assertFalse($this->check($this->mp4(false, 1000))['fast_start']);
        $this->assertNull($this->check('not a video at all')['fast_start']);
    }

    public function test_a_video_that_would_stall_is_refused_with_an_explanation(): void
    {
        Storage::fake('public');
        $this->actingAs(User::factory()->create());

        // Index at the end and 10 MB over 5 s = 16 Mbit/s: both problems.
        Livewire::test(ManageHomePage::class)
            ->fillForm(['hero_video' => [UploadedFile::fake()->createWithContent('heavy.mp4', $this->mp4(false, 10_000_000, 5))->mimeType('video/mp4')]])
            ->call('save')
            ->assertHasFormErrors(['hero_video'])
            ->assertSee('would stutter on the website');

        $this->assertNull(HomePage::first()?->hero_video);
    }

    public function test_a_web_optimized_video_is_accepted(): void
    {
        Storage::fake('public');
        $this->actingAs(User::factory()->create());

        Livewire::test(ManageHomePage::class)
            ->fillForm(['hero_video' => [UploadedFile::fake()->createWithContent('light.mp4', $this->mp4(true, 2_500_000))->mimeType('video/mp4')]])
            ->call('save')
            ->assertHasNoFormErrors();

        Storage::disk('public')->assertExists(HomePage::sole()->hero_video);
    }
}
