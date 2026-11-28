{{-- Message d'erreur d'un champ (design system) : icône info et phrase qui dit comment corriger. Paramètres : $id, $message. --}}
@if ($message)
<p class="lc-message-champ" id="{{ $id }}">@include('public.partials.icon', ['name' => 'info', 'small' => true])<span>{{ $message }}</span></p>
@endif
