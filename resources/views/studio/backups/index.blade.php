<x-layouts::app :title="__('backups.title')">
    <div class="pitmetric-app min-h-full w-full bg-pm-page px-4 py-5 pb-32 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-[1200px] space-y-5">
            <header class="pm-panel space-y-3 p-5 sm:p-7">
                <a class="text-sm font-bold text-pm-text-secondary" href="{{ route('studio.site.index') }}"><flux:icon.arrow-left class="mr-1 inline size-4" />{{ app()->getLocale() === 'it' ? 'Controlli e analisi' : 'Checks and analytics' }}</a>
                <h1 class="text-3xl font-black text-pm-text">{{ __('backups.title') }}</h1>
                <p class="text-sm text-pm-text-secondary">{{ __('backups.overview') }}</p>
                <div class="rounded-xl border border-pm-border bg-pm-subtle p-3 text-sm text-pm-warning" role="note">{{ __('backups.risk') }}</div>
                <div class="flex flex-wrap gap-2">
                    <form method="POST" action="{{ route('studio.backups.store') }}">
                        @csrf
                        <button class="pm-race-button disabled:opacity-50" @disabled(! $ready || $request)>{{ __('backups.create') }}</button>
                    </form>
                    <a class="pm-ghost-button" href="{{ route('studio.backups.index') }}">{{ __('backups.refresh') }}</a>
                </div>
            </header>
            @if (session('status'))
                <div role="status" class="pm-panel p-4 text-sm text-pm-success">{{ session('status') }}</div>
            @endif
            @if (! $ready)
                <div class="pm-panel p-5 text-pm-warning">{{ __('backups.storage.'.($storage_issue ?? 'missing')) }}</div>
            @else
                @if (! $catalog)
                    <div class="pm-panel p-4 text-sm text-pm-warning">{{ __('backups.waiting') }}</div>
                @elseif (time() - (int) ($catalog['updated_at'] ?? 0) > 600)
                    <div class="pm-panel p-4 text-sm text-pm-warning">{{ __('backups.stale') }}</div>
                @endif
                @php($current = $request ?? $result)
                @if ($current)
                    <section class="pm-panel flex flex-wrap items-center justify-between gap-3 p-4" role="status">
                        <div><h2 class="text-sm font-bold text-pm-text">{{ __('backups.status') }}</h2><p class="mt-1 text-sm text-pm-text-secondary">{{ __('backups.states.'.($current['state'] ?? $current['status'] ?? 'queued')) }}</p></div>
                        @if (($request['state'] ?? null) === 'uploading' && ($request['actor'] ?? null) === auth()->id())
                            <form method="POST" action="{{ route('studio.backups.cancel') }}">@csrf @method('DELETE')<button class="pm-ghost-button">{{ __('backups.cancel') }}</button></form>
                        @endif
                    </section>
                @endif
                <section class="pm-panel space-y-3 p-4 sm:p-5">
                    <h2 class="text-xl font-black text-pm-text">{{ __('backups.snapshots') }}</h2>
                    @forelse (($catalog['snapshots'] ?? []) as $snapshot)
                        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-pm-border p-3">
                            <div class="min-w-0"><p class="font-semibold text-pm-text">{{ \Illuminate\Support\Carbon::parse($snapshot['time'])->timezone('Europe/Rome')->format('d/m/Y H:i') }}</p><p class="font-mono text-xs text-pm-muted">{{ substr($snapshot['id'], 0, 12) }}</p></div>
                            <form method="POST" action="{{ route('studio.backups.export', $snapshot['id']) }}">@csrf<button class="pm-ghost-button disabled:opacity-50" @disabled($request || count($archives) >= 4)>{{ __('backups.export') }}</button></form>
                        </div>
                    @empty
                        <p class="py-4 text-sm text-pm-muted">{{ __('backups.empty') }}</p>
                    @endforelse
                </section>
                <section class="pm-panel space-y-3 p-4 sm:p-5">
                    <h2 class="text-xl font-black text-pm-text">{{ __('backups.archives') }}</h2>
                    <p class="text-sm text-pm-text-secondary">{{ __('backups.archive_hint') }}</p>
                    @foreach ($archives as $archive)
                        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-pm-border p-3">
                            <div><p class="font-bold text-pm-text">{{ \Illuminate\Support\Carbon::parse($archive['time'])->timezone('Europe/Rome')->format('d/m/Y H:i') }}</p><p class="text-xs text-pm-muted">{{ __('backups.origins.'.$archive['origin']) }} · {{ number_format($archive['size'] / 1048576, 1) }} MB</p></div>
                            <a class="pm-ghost-button" href="{{ route('studio.backups.download', $archive['id']) }}">{{ __('backups.download') }}</a>
                        </div>
                    @endforeach
                </section>
                <section class="pm-panel space-y-3 p-4 sm:p-5">
                    <h2 class="text-xl font-black text-pm-text">{{ __('backups.upload') }}</h2>
                    <p class="text-sm text-pm-text-secondary">{{ __('backups.upload_hint') }}</p>
                    <form data-backup-upload data-start="{{ route('studio.backups.upload') }}" data-chunk="{{ route('studio.backups.chunk', ['upload' => str_repeat('0', 32)]) }}" data-return="{{ route('studio.backups.index') }}" data-error="{{ __('backups.upload_error') }}" class="space-y-3">
                        @csrf
                        <label class="block text-sm font-bold text-pm-text" for="backup-file">{{ __('backups.upload') }}</label>
                        <input id="backup-file" type="file" accept=".tar" required @disabled($request || count($archives) >= 4) class="block w-full max-w-full rounded-xl border border-pm-border p-2 text-sm text-pm-text-secondary">
                        <progress data-progress value="0" max="100" class="hidden w-full"></progress>
                        <p data-message role="status" class="text-sm text-pm-text-secondary"></p>
                        <button type="submit" class="pm-race-button disabled:opacity-50" @disabled($request || count($archives) >= 4)>{{ __('backups.upload_start') }}</button>
                    </form>
                </section>
            @endif
        </div>
    </div>
</x-layouts::app>
