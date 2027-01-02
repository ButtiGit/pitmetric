@props(['title' => null, 'dashboardScope' => 'demo'])

<x-layouts::app.sidebar :title="$title ?? null" :show-quick-capture="true">
    @php
        $draftUser = auth()->user();
        $draftWorkspace = $draftUser?->can('team-write') ? app(\App\Services\WorkspaceContext::class)->currentId($draftUser) : null;
    @endphp
    <flux:main data-pm-workspace data-pm-draft-account="{{ $draftUser?->getKey() }}" :data-pm-draft-scope="$draftWorkspace !== null ? $draftUser->getKey().':'.$draftWorkspace : null" data-pm-draft-receipt="{{ session('pm_draft_receipt') }}" class="pitmetric-app pm-mobile-shell-main min-w-0 overflow-x-clip">
        @if ($draftWorkspace !== null)
            <script type="application/json" data-pm-draft-copy>@json(__('workspace-drafts'))</script>
        @endif
        <x-pitmetric.area-navigation />
        <x-pitmetric.workflow-nav />
        <x-pitmetric.follow-up-bell />
        <x-pitmetric.track-capture-feed />
        <x-pitmetric.mobile-dashboard :scope="$dashboardScope ?? 'demo'" />
        {{ $slot }}
        <x-pitmetric.mobile-navigation />
    </flux:main>
</x-layouts::app.sidebar>
