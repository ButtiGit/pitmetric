@props(['record', 'routeName', 'anchor' => null, 'query' => [], 'includeArchived' => false])

@php
    $available = $record !== null && ($includeArchived || ! method_exists($record, 'trashed') || ! $record->trashed());
    $href = $available
        ? (is_string($anchor) ? route($routeName, $query).'#'.$anchor.$record->getKey() : route($routeName, $record))
        : null;
@endphp

@if ($href)
    <a href="{{ $href }}" data-pm-related-record {{ $attributes->class(['break-words text-pm-accent underline underline-offset-4 hover:text-pm-text focus-visible:outline-2 focus-visible:outline-pm-accent']) }}>{{ $slot }}</a>
@else
    <span {{ $attributes->class(['break-words']) }}>{{ $slot }}</span>
@endif
