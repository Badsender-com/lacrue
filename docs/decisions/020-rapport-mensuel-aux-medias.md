# 020 · Rapport mensuel aux médias : totaux publiés sur la fiche, lettres comptées à l'envoi

Statut : décidé (25 novembre 2026), suite à la décision d'équipe du 24 novembre (T38).

## Contexte

T38 demande, pour chaque média repris, les clics vers ses articles et vers son infolettre, et le nombre de lettres où il est paru, mois par mois. L'équipe a décidé le 24 novembre : chiffres publiés sur la fiche publique du média (`/medias/{slug}`), seuil minimum avant d'afficher un nombre, aucune adresse de média gardée, lien envoyé à la main.

Les clics sont déjà comptés par média et par jour (`click_counts`, T25). Le nombre de lettres pourrait se recompter depuis `editions` et `edition_items`, mais les éditions sont effacées après 90 jours par défaut (`send.editions_retention_days`, `lacrue:purge-editions`) : un rapport sur 6 mois ne pourrait pas s'appuyer dessus.

## Décision

- **Table `media_monthly_stats`** (media_id, month « AAAA-MM » en heure de l'instance, letters) : aucune colonne d'abonné ni d'édition. Elle est tenue au moment de l'envoi (`MonthlyLetterCounter`), dans la même transaction que le passage de l'édition de « composée » à « envoyée » : seule la passe qui fait ce passage compte la lettre, un envoi rejoué ne compte pas deux fois. Un média compte une fois par lettre, quel que soit son nombre d'articles. Une lettre annulée, en échec, vide, la lettre de bienvenue, la lettre de test et la rubrique « Découvrir un média » ne comptent pas. La migration reprend une fois les éditions envoyées encore gardées.
- **Mois civil en heure de Paris** : les clics sont déjà datés du jour local ; une lettre est rangée dans le mois local de son heure prévue.
- **Seuil** : `media_report.min_count`, 10 par défaut (jamais sous 1). Sous le seuil, la fiche écrit « moins de 10 », zéro compris : distinguer « aucun » de « moins de 10 » dirait qu'au moins un lecteur a cliqué, ce qu'un petit média qui connaît un de ses lecteurs pourrait relier à lui. Le seuil s'applique au total du mois, case par case ; aucune ligne ni colonne de total n'est publiée (un total permettrait de retrouver une case masquée par différence).
- **Période** : `media_report.months`, 6 par défaut (le mois en cours, marqué « en cours », et les 5 d'avant), jamais avant le premier mois où l'instance a compté quelque chose (tous médias confondus).
- **Médias concernés** : seulement les médias repris. Un média écarté l'a souvent été à sa demande ou pour sa ligne ; un média « à suivre » n'est pas dans les lettres. Leurs compteurs restent en base : si le média est repris de nouveau, son historique réapparaît.
- **Administration** : `/admin/rapports` liste, pour un mois (le dernier mois terminé par défaut), les chiffres tels que chaque média les voit et le lien `/medias/{slug}#rapport` à lui envoyer.
- Le calcul (sommes par mois, période, seuil) est une classe sans base (`MonthlyReportBuilder`), testée aux bords.

## Conséquences

- Les compteurs mensuels sont gardés tant que l'instance existe, comme `click_counts` : ce sont des totaux par média, sans donnée personnelle (registre vie privée, fiche « Mesure des clics »).
- Le mois en cours change chaque jour : une différence d'un jour à l'autre donne les clics d'une journée, granularité déjà comptée, jamais une personne.
- Les lettres envoyées avant la mise en service et déjà effacées ne sont pas reprises (aucune ne l'était au 25 novembre 2026 : le premier envoi réel date de novembre 2026).
