<?php

namespace App\Services;

use App\Models\Driver;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DriverRegistrationService
{
    /** @param array<string, mixed> $data */
    public function create(Workspace $workspace, array $data): Driver
    {
        $name = Str::squish((string) $data['display_name']);
        if ($name === '') {
            throw ValidationException::withMessages(['display_name' => __('validation.required', ['attribute' => __('driver-cockpit.name')])]);
        }
        $number = filled($data['racing_number'] ?? null) ? trim((string) $data['racing_number']) : null;
        $licence = filled($data['licence_reference'] ?? null) ? trim((string) $data['licence_reference']) : null;

        return DB::transaction(function () use ($workspace, $name, $number, $licence, $data): Driver {
            Workspace::query()->whereKey($workspace->id)->lockForUpdate()->firstOrFail();

            $duplicate = Driver::withTrashed()->where('workspace_id', $workspace->id)
                ->where(function ($matches) use ($name, $number, $licence): void {
                    $matches->where(function ($identity) use ($name, $number, $licence): void {
                        $identity->whereRaw('LOWER(display_name) = ?', [Str::lower($name)])
                            ->where('racing_number', $number);
                        if ($licence !== null) {
                            $identity->where(fn ($reference) => $reference->whereNull('licence_reference')
                                ->orWhereRaw('LOWER(licence_reference) = ?', [Str::lower($licence)]));
                        }
                    });

                    if ($licence !== null) {
                        $matches->orWhereRaw('LOWER(licence_reference) = ?', [Str::lower($licence)]);
                    }
                })->exists();

            if ($duplicate) {
                throw ValidationException::withMessages(['display_name' => __('driver-cockpit.duplicate')]);
            }

            return Driver::create([
                'display_name' => $name,
                'racing_number' => $number,
                'licence_reference' => $licence,
                'notes' => $data['notes'] ?? null,
                'status' => 'active',
            ]);
        }, 3);
    }
}
