<?php

namespace App\Services;

use App\Models\User;
use App\Models\WorkspaceMembership;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * @phpstan-type Preset array{id: string, name: string, parameters: array<string, string>}
 * @phpstan-type Preferences array<string, list<Preset>>
 */
final class WorkspaceListPreferences
{
    public const LIMIT = 10;

    private ?bool $ready = null;

    public function __construct(private readonly WorkspaceContext $context) {}

    public function ready(): bool
    {
        return $this->ready ??= $this->context->isMembershipReady() && Schema::hasColumn('workspace_user', 'list_filter_presets');
    }

    /** @return list<Preset> */
    public function forList(User $user, string $list): array
    {
        if (! $this->ready() || ! in_array($list, WorkspaceListFilters::LISTS, true)) {
            return [];
        }

        return $this->decode($this->membership($user)->value('list_filter_presets'))[$list] ?? [];
    }

    /** @param array<string, string> $parameters */
    public function save(User $user, string $list, string $name, array $parameters): void
    {
        abort_unless($this->ready(), 503);
        DB::transaction(function () use ($user, $list, $name, $parameters): void {
            $membership = $this->membership($user);
            $row = (clone $membership)->lockForUpdate()->first();
            abort_if($row === null, 403);
            $preferences = $this->decode($row->list_filter_presets);
            $presets = $preferences[$list] ?? [];
            if (count($presets) >= self::LIMIT) {
                throw ValidationException::withMessages(['preset_name' => __('list-filters.presets.limit', ['count' => self::LIMIT])]);
            }
            foreach ($presets as $preset) {
                if (mb_strtolower($preset['name']) === mb_strtolower($name)) {
                    throw ValidationException::withMessages(['preset_name' => __('list-filters.presets.duplicate')]);
                }
            }

            $presets[] = ['id' => (string) Str::uuid(), 'name' => $name, 'parameters' => $parameters];
            $preferences[$list] = $presets;
            $membership->update(['list_filter_presets' => json_encode($preferences, JSON_THROW_ON_ERROR)]);
        });
    }

    public function remove(User $user, string $list, string $id): void
    {
        abort_unless($this->ready(), 503);
        DB::transaction(function () use ($user, $list, $id): void {
            $membership = $this->membership($user);
            $row = (clone $membership)->lockForUpdate()->first();
            abort_if($row === null, 403);
            $preferences = $this->decode($row->list_filter_presets);
            $presets = $preferences[$list] ?? [];
            $remaining = array_values(array_filter($presets, fn (array $preset): bool => $preset['id'] !== $id));
            abort_if(count($remaining) === count($presets), 404);
            $preferences[$list] = $remaining;
            $membership->update(['list_filter_presets' => json_encode($preferences, JSON_THROW_ON_ERROR)]);
        });
    }

    private function membership(User $user): Builder
    {
        return DB::table('workspace_user')
            ->where('workspace_id', $this->context->currentId($user))
            ->where('user_id', $user->getKey())
            ->where('status', 'active')
            ->whereIn('role', WorkspaceMembership::ROLES);
    }

    /** @return Preferences */
    private function decode(mixed $value): array
    {
        if (! is_string($value)) {
            return [];
        }

        /** @var Preferences|null $preferences */
        $preferences = json_decode($value, true, flags: JSON_THROW_ON_ERROR);

        return $preferences ?? [];
    }
}
