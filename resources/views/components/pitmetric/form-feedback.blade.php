@props(['errorVariant' => 'danger'])

@if (session('status'))
    <x-pitmetric.feedback variant="success">{{ session('status') }}</x-pitmetric.feedback>
@endif
@if (session('error'))
    <x-pitmetric.feedback :variant="$errorVariant">{{ session('error') }}</x-pitmetric.feedback>
@endif
@if ($errors->any())
    <x-pitmetric.feedback variant="danger" :title="__('workflow.validation_failed')" data-pm-page-errors>
        <ul class="mt-1 list-disc space-y-1 ps-5">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </x-pitmetric.feedback>
@endif
