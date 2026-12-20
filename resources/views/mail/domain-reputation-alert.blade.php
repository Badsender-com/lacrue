@if ($listed !== [])
{{ count($listed) === 1 ? 'Un domaine vers lequel renvoient les lettres vient d’être inscrit' : 'Des domaines vers lesquels renvoient les lettres viennent d’être inscrits' }} sur une liste de domaines de spam ou d’hameçonnage. Leurs liens ne partent plus dans les lettres tant qu’ils y restent.

@foreach ($listed as $row)
- {{ $row['domain'] }} ({{ implode(', ', $row['lists']) }})
@if ($row['media'])
  Média : {{ $row['media'] }}@if ($row['mediaUrl']) ({{ $row['mediaUrl'] }})@endif

@endif
@if ($row['editUrl'])
  Fiche dans l’administration : {{ $row['editUrl'] }}
@endif
@endforeach

Le plus souvent, le site du média a été piraté. Prévenez le média : il peut vérifier son site et demander la sortie de la liste, sur la page de recherche de la liste concernée (Spamhaus : https://check.spamhaus.org/, SURBL : https://surbl.org/surbl-analysis, URIBL : https://admin.uribl.com/).
@endif
@if ($cleared !== [])

{{ count($cleared) === 1 ? 'Sorti des listes, ses liens reviennent dans les lettres :' : 'Sortis des listes, leurs liens reviennent dans les lettres :' }}
@foreach ($cleared as $row)
- {{ $row['domain'] }}@if ($row['media']) ({{ $row['media'] }})@endif

@endforeach
@endif

Tous les domaines inscrits : {{ $feedsUrl }}

Message automatique de {{ $instanceName }}, envoyé aux comptes d’administration.
