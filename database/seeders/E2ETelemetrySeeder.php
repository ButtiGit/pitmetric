<?php

namespace Database\Seeders;

use App\Models\Session;
use App\Models\TelemetryImport;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use RuntimeException;

class E2ETelemetrySeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('E2ETelemetrySeeder may only run in local or testing environments.');
        }

        $user = User::query()->where('email', E2EBrowserSeeder::EMAIL)->firstOrFail();
        Auth::login($user);

        try {
            $session = Session::query()->whereHas('vehicle', fn ($query) => $query->where('name', 'E2E Print Kart'))->firstOrFail();

            foreach (['A', 'B'] as $index => $suffix) {
                $filename = 'E2E telemetry '.$suffix.'.csv';
                $import = TelemetryImport::query()->create([
                    'session_id' => $session->id,
                    'vehicle_id' => $session->vehicle_id,
                    'source_vendor' => 'generic',
                    'source_format' => 'csv',
                    'original_filename' => $filename,
                    'storage_path' => 'e2e/'.$filename,
                    'sha256' => hash('sha256', $filename),
                    'channel_keys' => ['speed_kmh', 'rpm'],
                    'sample_count' => 3,
                    'duration_ms' => 2000,
                    'imported_by' => $user->id,
                    'imported_at' => now()->addSeconds($index),
                ]);

                for ($sample = 0; $sample < 3; $sample++) {
                    $import->samples()->create([
                        'sequence' => $sample,
                        'elapsed_ms' => $sample * 1000,
                        'distance_meters' => $index === 0 ? $sample * 10 : null,
                        'latitude' => 45 + $sample * 0.0001,
                        'longitude' => 7 + $sample * 0.0001 + $index * 0.00002,
                        'speed_kmh' => $index === 1 && $sample === 1 ? null : 40 + $sample * 10 + $index * 4,
                        'channels' => ['rpm' => 3000 + $sample * 500],
                    ]);
                }
            }
        } finally {
            Auth::logout();
        }
    }
}
