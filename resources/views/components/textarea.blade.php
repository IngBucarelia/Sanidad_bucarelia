@props([
    'name' => null,
    'id' => null,
    'label' => null,
    'value' => null,
    'placeholder' => '',
    'hint' => null,
    'error' => null,
    'required' => false,
    'disabled' => false,
    'rows' => 4,
])

@php
    $textareaId = $id ?? $name ?? uniqid('textarea-');
    $validationError = $error ?? ($name && isset($errors) && $errors->has($name) ? $errors->first($name) : null);
    $hasError = filled($validationError);
    $resolvedValue = $name ? old($name, $value) : $value;
    $describedBy = $hasError ? $textareaId.'-error' : ($hint ? $textareaId.'-hint' : null);

    $classes = 'block w-full rounded-2xl border bg-surface px-4 py-2.5 text-sm text-text placeholder:text-text/40 shadow-soft-sm transition focus:outline-none focus:ring-2 disabled:cursor-not-allowed disabled:bg-background disabled:text-text/60 '.($hasError
        ? 'border-danger focus:border-danger focus:ring-danger/20'
        : 'border-border focus:border-primary focus:ring-primary/20');
@endphp

<div>
    @if ($label)
        <label for="{{ $textareaId }}" class="mb-1.5 block text-sm font-medium text-text">
            {{ $label }}
            @if ($required)
                <span class="text-danger" aria-hidden="true">*</span>
            @endif
        </label>
    @endif

    <textarea
        id="{{ $textareaId }}"
        @if ($name) name="{{ $name }}" @endif
        rows="{{ $rows }}"
        placeholder="{{ $placeholder }}"
        @required($required)
        @disabled($disabled)
        @if ($hasError) aria-invalid="true" @endif
        @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
        {{ $attributes->merge(['class' => $classes]) }}
    >{{ $resolvedValue }}</textarea>

    @if ($hasError)
        <p id="{{ $textareaId }}-error" class="mt-1.5 text-sm text-danger">{{ $validationError }}</p>
    @elseif ($hint)
        <p id="{{ $textareaId }}-hint" class="mt-1.5 text-sm text-text/60">{{ $hint }}</p>
    @endif
</div>
