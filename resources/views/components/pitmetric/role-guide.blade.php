@props(['path', 'expanded' => false])

<details id="pm-role-guide" class="pm-panel min-w-0 p-4 sm:p-5" data-pm-role-guide="{{ $path['role'] }}" @if ($expanded) open @endif>
    <summary class="cursor-pointer break-words text-base font-semibold text-pm-text">
        {{ __('role-guide.title', ['role' => __('role-guide.roles.'.$path['role'].'.label')]) }}
    </summary>
    <p class="mt-2 text-sm text-pm-text-secondary">{{ __('role-guide.roles.'.$path['role'].'.description') }}</p>
    <ol class="mt-3 grid min-w-0 gap-2 sm:grid-cols-2 xl:grid-cols-3">
        @foreach ($path['steps'] as $step)
            <li class="min-w-0">
                <a href="{{ route($step['route']) }}" class="flex h-full min-w-0 items-start gap-3 rounded-lg border border-pm-border bg-pm-subtle p-3 transition hover:border-pm-border-strong focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-pm-accent" data-pm-role-step="{{ $step['key'] }}">
                    <span class="grid size-7 shrink-0 place-items-center rounded-lg border border-pm-border bg-pm-surface text-xs font-bold text-pm-text" aria-hidden="true">{{ $loop->iteration }}</span>
                    <span class="min-w-0 flex-1">
                        <span class="block break-words text-sm font-bold text-pm-text">{{ __('role-guide.steps.'.$step['key'].'.label') }}</span>
                        <span class="mt-1 block break-words text-xs leading-5 text-pm-text-secondary">{{ __('role-guide.steps.'.$step['key'].'.description') }}</span>
                    </span>
                    <span class="shrink-0 text-pm-accent" aria-hidden="true">→</span>
                </a>
            </li>
        @endforeach
    </ol>
</details>
