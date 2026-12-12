# ADR 041 · Médias écartés : sans fiche publique, et critère de ligne éditoriale

Date : 12 décembre 2026. Statut : accepté.

## Contexte

Un média écarté par l'équipe (`follow_status = excluded`) sortait des lettres et de la liste publique, mais gardait sa fiche, `/medias/{slug}`, avec la raison de l'écart. « La règle » ne connaissait que deux conditions d'entrée : un flux RSS lisible, et un média qui publie encore.

La revue d'un média belge a relevé des contenus qui contestent les connaissances scientifiques établies sur le covid et les vaccins. L'équipe ne veut pas que ce média soit repris, ni qu'il apparaisse sur le site.

## Décision

1. **L'équipe décide des médias repris.** « La règle » le dit, et ajoute un critère : un média qui diffuse des contenus contraires aux connaissances scientifiques établies (vaccins, climat…) ou des thèses complotistes n'est pas repris.
2. **Un média écarté n'a plus de fiche publique** : `MediaDirectoryController::show` répond 404. Il n'est déjà ni dans les lettres, ni dans la liste, ni dans les choix des abonnés ; il sort aussi du plan du site (`SitemapController`), qui le listait encore.
3. **La raison de l'écart devient interne** : elle se lit dans l'administration, par le serveur MCP et dans l'export des médias (`data/medias.csv`, colonne `raison_ecart`), qui sert à ne pas le réimporter.

## Conséquences

- Les médias écartés parce qu'ils ne publient plus perdent aussi leur fiche. C'est voulu : la fiche servait surtout au diagnostic d'un média qu'on pourrait reprendre.
- L'export des médias, versionné dans le dépôt public, garde le nom et la raison des médias écartés. Une raison s'écrit donc en restant factuelle.
- Rien n'est effacé en base : rendre la décision au diagnostic (`reinstate`) rend sa fiche au média.
