<?php

namespace Tests\Feature;

use App\Models\Participant;
use App\Models\Workcode;
use App\Services\FcmService;
use App\Services\SelfCheckInTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class AttendanceStatePushTest extends TestCase
{
    use RefreshDatabase;

    public function test_self_checkin_attendance_triggers_participant_state_sync(): void
    {
        Storage::fake('private');
        $participant = Participant::create([
            'nama' => 'Peserta Push',
            'nis_nip' => 'push-'.Str::random(8),
        ]);
        $workcode = Workcode::create(['nama_workcode' => 'Workcode Push', 'kategori' => 'workcode', 'is_active' => true]);
        $token = app(SelfCheckInTokenService::class)->tokenFor($workcode);

        $fcm = $this->mock(FcmService::class);
        $fcm->shouldReceive('sendStateChanged')->once()->withArgs(function ($target, $reason) use ($participant): bool {
            return $target instanceof Participant && $target->is($participant) && $reason === 'attendance';
        });

        $this->postJson(route('self-checkin.submit', $token), [
            'participant_id' => $participant->id,
            'device_id' => 'dev-push',
            'signature' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=',
        ])
            ->assertOk()
            ->assertJsonPath('status', 'success');
    }
}
