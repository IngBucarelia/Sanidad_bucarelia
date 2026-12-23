@props([
    'name' => null,
    'id' => null,
    'label' => null,
    'options' => [],
    'placeholder' => null,
    'selected' => null,
    'hint' => null,
    'error' => null,
    'required' => false,
    'disabled' => false,
])

@php
    $selectId = $id ?? $name ?? uniqid('select-');
    $validationError = $error ?? ($name && isset($errors) && $errors->has($name) ? $errors->first($name) : null);
    $hasError = filled($validationError);
    $resolvedSelected = $name ? old($name, $selected) : $selected;
    $describedBy = $hasError ? $selectId.'-error' : ($hint ? $selectId.'-hint' : null);

    $classes = 'block w-full appearance-none rounded-2xl border bg-surface py-2.5 pl-4 pr-11 text-sm text-text shadow-soft-sm transition focus:outline-none focus:ring-2 disabled:cursor-not-allowed disabled:bg-background disabled:text-text/60 '.($hasError
        ? 'border-danger focus:border-danger focus:ring-danger/20'
        : 'border-border focus:border-primary focus:ring-primary/20');
@endphp

<div>
    @if ($label)
        <label for="{{ $selectId }}" class="mb-1.5 block text-sm font-medium text-text">
            {{ $label }}
            @if ($required)
                <span class="text-danger" aria-hidden="true">*</span>
            @endif
        </label>
    @endif

    <div class="relative">
        <select
            id="{{ $selectId }}"
            @if ($name) name="{{ $name }}" @endif
            @required($required)
            @disabled($disabled)
            @if ($hasError) aria-invalid="true" @endif
            @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
            {{ $attributes->merge(['class' => $classes]) }}
        >
            @if (filled($placeholder))
                <option value="">{{ $placeholder }}</option>
            @endif

            @foreach ($options as $optionValue => $optionLabel)
                <option value="{{ $optionValue }}" @selected((string) $optionValue === (string) $resolvedSelected)>
                    {{ $optionLabel }}
                </option>
            @endforeach
        </select>

        <span class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-text/50" aria-hidden="true">
            <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor">
                <path fill-rule="evenodd" d="M5.22 8.22a.75.75 0 0 1 1.06 0L10 11.94l3.72-3.72a.75.75 0 1 1 1.06 1.06l-4.25 4.25a.75.75 0 0 1-1.06 0L5.22 9.28a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd" />
            </svg>
        </span>
    </div>

    @if ($hasError)
        <p id="{{ $selectId }}-error" class="mt-1.5 text-sm text-danger">{{ $validationError }}</p>
    @elseif ($hint)
        <p id="{{ $selectId }}-hint" class="mt-1.5 text-sm text-text/60">{{ $hint }}</p>
    @endif
</div>
