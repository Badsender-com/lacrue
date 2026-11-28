{{-- Règles propres aux formulaires du parcours (inscription, réglages), avec les seuls jetons du design system. --}}
@push('styles')
<style>
    [hidden] { display: none !important; }
    .lc-piege { position: absolute; left: -10000px; top: auto; width: 1px; height: 1px; overflow: hidden; }
    .lc-message h2.lc-message-titre { margin: 0 0 4px; font-size: 17px; line-height: 1.3; }
    .lc-champs-ligne { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: var(--espace-2); align-items: end; }
    .lc-depliant > summary { display: flex; align-items: center; gap: var(--espace-1); min-height: var(--zone-clic); cursor: pointer; list-style: none; }
    .lc-depliant > summary::-webkit-details-marker { display: none; }
    .lc-depliant[open] > summary .lc-icone { transform: rotate(180deg); }
    .lc-depliant > .lc-grille-2 { margin-top: var(--espace-1); }
    .lc-option strong small { font-family: var(--font-texte); font-weight: 400; font-size: inherit; color: var(--encre-douce); }
    .lc-carte--detail { align-items: flex-start; }
    .lc-carte--detail > span > strong { display: block; font-family: var(--font-titre); font-weight: 600; }
    .lc-carte--detail > span > span { display: block; margin-top: 2px; font-size: 15px; font-weight: 400; color: var(--encre-douce); }
    .lc-colonne { max-width: var(--colonne-texte); }
    .lc-bloc { border-top: 1px solid var(--filet); padding-top: var(--espace-4); }
</style>
@endpush
