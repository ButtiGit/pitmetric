@props(['sources', 'context', 'contextKey' => '', 'fields', 'buttonLabel', 'sourceLabel', 'emptyLabel'])

<div data-pm-prefill data-pm-prefill-context="{{ $context }}" data-pm-prefill-context-key="{{ $contextKey }}" data-pm-prefill-fields="{{ implode(',', $fields) }}" data-pm-prefill-source-label="{{ $sourceLabel }}" data-pm-prefill-empty="{{ $emptyLabel }}" data-pm-prefill-applied="{{ __('workspace-prefill.applied') }}" data-pm-prefill-partial="{{ __('workspace-prefill.partial') }}" {{ $attributes->class(['flex flex-wrap items-center justify-between gap-2 rounded-xl border border-pm-border bg-pm-subtle p-3']) }}>
    <script type="application/json" data-pm-prefill-sources>{!! \Illuminate\Support\Js::encode($sources) !!}</script>
    <p class="min-w-0 flex-1 break-words text-xs text-pm-text-secondary" role="status" data-pm-prefill-status>{{ $emptyLabel }}</p>
    <button class="pm-ghost-button min-h-11" type="button" data-pm-prefill-apply disabled>{{ $buttonLabel }}</button>
</div>
