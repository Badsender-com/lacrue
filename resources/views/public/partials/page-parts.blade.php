{{-- Règles des pages du parcours (merci, confirmation, désinscription, fins), avec les seuls jetons du design system. --}}
@push('styles')
<style>
    .lc-texte .lc-message { margin: var(--espace-3) 0; }
    .lc-texte .lc-message p { margin: 0; }
    .lc-action { display: flex; flex-direction: column; align-items: flex-start; gap: var(--espace-2); margin-top: var(--espace-4); max-width: var(--colonne-texte); }
    .lc-action form { margin: 0; }
    .lc-sorties { margin-top: var(--espace-4); }
</style>
@endpush
