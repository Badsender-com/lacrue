{{-- Icônes du design system, en SVG en ligne (stroke="currentColor") pour suivre le thème. --}}
@php($paths = [
    'info' => '<circle cx="12" cy="12" r="9"/><path d="M12 11 V17 M12 7 H12.01"/>',
    'valider' => '<path d="M4 12 L9 17 L20 6"/>',
    'chercher' => '<circle cx="10" cy="10" r="6"/><path d="M15 15 L21 21"/>',
    'lettre' => '<rect x="3" y="5" width="18" height="14"/><path d="M3 6 L12 13 L21 6"/>',
    'prive' => '<rect x="5" y="11" width="14" height="10"/><path d="M8 11 V7 A4 4 0 0 1 16 7 V11"/>',
    'media' => '<rect x="3" y="4" width="18" height="13"/><path d="M8 21 H16 M12 17 V21"/>',
    'regle' => '<rect x="3" y="7" width="18" height="10"/><path d="M7 7 V11 M11 7 V13 M15 7 V11 M19 7 V11"/>',
    'chevron' => '<polyline points="6,9 12,15 18,9"/>',
    'filtres' => '<path d="M4 6 H20 M4 12 H14 M4 18 H20"/><path d="M17 9 L21 12 L17 15 Z" class="marque"/>',
])
<svg class="lc-icone{{ ($small ?? false) ? ' lc-icone--20' : '' }}" viewBox="0 0 24 24" aria-hidden="true" focusable="false">{!! $paths[$name] !!}</svg>
