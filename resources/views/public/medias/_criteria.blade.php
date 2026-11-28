{{-- Critères d'un diagnostic, par niveau. $criteria : critères groupés par niveau ; $h : niveau du titre des groupes. --}}
@php($h = $h ?? 3)
@foreach ($levels as $level)
    @php($items = $criteria->get($level->value, collect()))
    @if ($items->isNotEmpty())
        @if ($level === App\Domain\Feeds\Diagnostic\DiagnosticLevel::Good)
            <h{{ $h }} class="level good">@include('public.partials.icon', ['name' => 'valider', 'small' => true])Ce qui va bien</h{{ $h }}>
            <ul class="lc-liste lc-liste--puces">
                @foreach ($items as $item)<li><span><strong>{{ $item['label'] }}</strong> : {{ $item['text'] }}</span></li>@endforeach
            </ul>
        @else
            <h{{ $h }} class="level {{ $level->value }}">@include('public.partials.icon', ['name' => 'info', 'small' => true]){{ ['blocking' => 'Ce qui bloque', 'improve' => 'À améliorer', 'info' => 'À savoir'][$level->value] }}</h{{ $h }}>
            <ul class="criteria">
                @foreach ($items as $item)
                    <li class="criterion {{ $item['level'] }}">
                        <p class="criterion-label">{{ $item['label'] }}</p>
                        <p>{{ $item['text'] }}</p>
                        @if ($item['advice'] !== '')<p class="advice"><strong>Conseil :</strong> {{ $item['advice'] }}</p>@endif
                    </li>
                @endforeach
            </ul>
        @endif
    @endif
@endforeach
