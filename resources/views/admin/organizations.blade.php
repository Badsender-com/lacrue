@extends('admin.layout')

@section('title', 'Organisations')

@push('styles')
<style>
    .organization { background: var(--sheet); border: 1px solid var(--rule); padding: .75rem 1rem; display: grid; gap: .5rem 1rem; grid-template-columns: minmax(0, 1fr) minmax(0, 1.4fr) auto; align-items: end; margin: 0 0 .5rem; }
    .organization > * { min-width: 0; }
    .organization label { display: grid; gap: .25rem; font: 700 .85rem/1.2 var(--titre); }
    .organization input { width: 100%; }
    .organization p { grid-column: 1 / -1; margin: 0; }
    @media (max-width: 700px) { .organization { grid-template-columns: minmax(0, 1fr); } }
</style>
@endpush

@section('content')
    <h1>Organisations</h1>
    <p class="muted">
        Syndicats, coopératives ou réseaux dont des médias sont membres. Le nom et le site sont publics : ils paraissent sur la fiche des médias membres, et l’annuaire se filtre par organisation.
        Cela ne change rien au choix des articles. Un média se rattache à une organisation depuis sa fiche.
    </p>

    @if (session('status'))
        <p class="status" role="status">{{ session('status') }}</p>
    @endif
    @if ($errors->any())
        <div class="errors" role="alert">
            <p><strong>Rien n’a été enregistré.</strong></p>
            <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    @php($failed = $errors->any() ? (string) old('form') : null)

    <h2>Ajouter une organisation</h2>
    <form method="post" action="{{ route('admin.organizations.store') }}" class="organization" novalidate>
        @csrf
        <label>Nom <input name="name" required maxlength="100" value="{{ $failed === 'new' ? old('name') : '' }}"></label>
        <label>Site (adresse) <input type="url" name="website_url" inputmode="url" maxlength="2048" value="{{ $failed === 'new' ? old('website_url') : '' }}"></label>
        <button type="submit">Ajouter</button>
    </form>

    <h2>Organisations connues</h2>
    @forelse ($organizations as $organization)
        @php($retry = $failed === (string) $organization->id)
        <form method="post" action="{{ route('admin.organizations.update', $organization) }}" class="organization" aria-label="{{ $organization->name }}" novalidate>
            @csrf
            <label>Nom <input name="name" required maxlength="100" value="{{ $retry ? old('name') : $organization->name }}"></label>
            <label>Site (adresse) <input type="url" name="website_url" inputmode="url" maxlength="2048" value="{{ $retry ? old('website_url') : $organization->website_url }}"></label>
            <button type="submit" class="secondary">Enregistrer</button>
            <p><a href="{{ route('admin.media', ['organisation' => $organization->slug]) }}">{{ $organization->media_count }} {{ $organization->media_count > 1 ? 'médias membres' : 'média membre' }}</a></p>
        </form>
    @empty
        <p>Aucune organisation pour l’instant.</p>
    @endforelse
@endsection
