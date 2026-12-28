@php
    $nodeId = (int) $node['id'];
    $nodeTitle = trim((string) ($node['title'] ?? '')) !== '' ? (string) $node['title'] : 'Sin título';
    $nodeSelected = (int) $selectedScreenId === $nodeId;
    $nodeHasIssue = (bool) ($node['has_issue'] ?? false);
@endphp

<li>
    <div class="rounded-2xl border p-2.5 shadow-soft-sm transition {{ $nodeSelected ? 'border-primary bg-primary/5' : ($nodeHasIssue ? 'border-warning/60 bg-warning/5' : 'border-border bg-surface') }}">
        <div class="flex items-start gap-2.5">
            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl {{ $nodeSelected ? 'bg-primary text-white' : 'bg-background text-primary' }}" aria-hidden="true">
                <x-form-icon :name="($node['is_start'] ?? false) ? 'start' : $node['type']" class="h-4 w-4" />
            </span>

            <div class="min-w-0 flex-1">
                <button
                    type="button"
                    wire:click="selectScreen({{ $nodeId }})"
                    wire:loading.attr="disabled"
                    wire:target="selectScreen"
                    aria-current="{{ $nodeSelected ? 'true' : 'false' }}"
                    class="block w-full rounded-lg text-left focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/30 disabled:cursor-wait disabled:opacity-60"
                >
                    <span class="block break-words text-xs font-semibold {{ $nodeSelected ? 'text-primary' : 'text-text' }}">
                        {{ $nodeTitle }}
                    </span>
                    <span class="mt-0.5 block text-[10px] font-medium text-text/50">{{ $node['type_label'] }}</span>
                    @if (($node['type'] ?? '') === \App\Models\FormScreen::TYPE_UNKNOWN && ! empty($node['source_type']))
                        <span class="mt-0.5 block break-all font-mono text-[9px] text-warning">{{ $node['source_type'] }}</span>
                    @endif
                </button>
            </div>

            <div class="flex shrink-0 flex-wrap justify-end gap-1">
                @if ($node['is_start'] ?? false)
                    <span class="rounded-full bg-primary px-2 py-0.5 text-[10px] font-semibold text-white">Inicio</span>
                @endif
                @if ($node['is_return_point'] ?? false)
                    <span class="rounded-full bg-accent px-2 py-0.5 text-[10px] font-semibold text-text">Retorno</span>
                @endif
                @if ($nodeHasIssue)
                    <span class="rounded-full bg-warning/20 px-2 py-0.5 text-[10px] font-semibold text-text">Revisar</span>
                @endif
            </div>
        </div>

        @if (! empty($node['branches']))
            <ul class="ml-3 mt-2.5 space-y-2 border-l-2 border-accent pl-3">
                @foreach ($node['branches'] as $branch)
                    <li>
                        <p class="text-[11px] font-semibold leading-snug text-primary">
                            Si elige «{{ $branch['option_label'] }}»:
                        </p>
                        <ul class="mt-1.5 space-y-2">
                            @foreach ($branch['screens'] as $childNode)
                                @include('livewire.projects.partials.form-builder-flow-node', [
                                    'node' => $childNode,
                                    'selectedScreenId' => $selectedScreenId,
                                ])
                            @endforeach
                        </ul>
                    </li>
                @endforeach
            </ul>
        @endif

        @if (! empty($node['edges']))
            <ul class="ml-3 mt-2.5 space-y-1 border-l-2 border-primary/20 pl-3">
                @foreach ($node['edges'] as $edge)
                    <li class="rounded-xl bg-background/60 px-2.5 py-2 text-[11px] leading-relaxed text-text/65">
                        <strong class="text-text">
                            {{ match ($edge['kind'] ?? '') {
                                'option' => 'Opción',
                                'button' => 'Botón',
                                default => 'Pantalla',
                            } }}
                            «{{ $edge['label'] }}»
                        </strong>
                        →
                        {{ $edge['target'] ?? 'Sin destino' }}
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</li>
