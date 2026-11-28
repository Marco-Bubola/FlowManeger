{{-- Jeito de usar uma parte do móvel no montador: não tem / vira variação / cliente escolhe --}}
<div class="fv-mode {{ $none ? 'is-3' : '' }}" role="radiogroup">
    @if($none)
        <button type="button" wire:click="fvSetMode('{{ $part }}', 'none')" class="{{ $cur === 'none' ? 'on' : '' }}" data-testid="fv-{{ $part }}-none">
            <i class="bi bi-slash-circle"></i><span><b>Não tem</b><small>{{ $part === 'madeira' ? 'Sem madeira nem MDF' : 'Sem estofado' }}</small></span>
        </button>
    @endif
    <button type="button" wire:click="fvSetMode('{{ $part }}', 'variation')" class="{{ $cur === 'variation' ? 'on' : '' }}" data-testid="fv-{{ $part }}-variation">
        <i class="bi bi-diagram-3"></i><span><b>Vira variação</b><small>Cada opção com estoque próprio</small></span>
    </button>
    <button type="button" wire:click="fvSetMode('{{ $part }}', 'choice')" class="{{ $cur === 'choice' ? 'on' : '' }}" data-testid="fv-{{ $part }}-choice">
        <i class="bi bi-hand-index-thumb"></i><span><b>Cliente escolhe no portal</b><small>Sob encomenda, sem criar variações</small></span>
    </button>
</div>
