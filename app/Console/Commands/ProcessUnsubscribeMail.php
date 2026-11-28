<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Subscriptions\Mailbox\UnsubscribeMailbox;
use App\Domain\Subscriptions\Preferences;
use App\Domain\Subscriptions\SignupStats;
use App\Domain\Subscriptions\UnsubscribeMail;
use App\Enums\SubscriberStatus;
use Illuminate\Console\Command;

/**
 * Relève de la boîte de désinscription par email (ADR 011), chaque heure : pour chaque message
 * non lu adressé à lacrue-unsub+<numéro>.<empreinte>@…, l'abonné est effacé, comme par le lien
 * de désinscription, puis le message est supprimé (il contient l'adresse de l'expéditeur). Un
 * message sans adresse reconnue est marqué lu et laissé à l'équipe. La sortie ne donne que des
 * nombres.
 */
final class ProcessUnsubscribeMail extends Command
{
    protected $signature = 'lacrue:process-unsubscribe-mail';

    protected $description = 'Relève la boîte de désinscription par email et efface les abonnés désignés';

    public function handle(UnsubscribeMail $addresses, UnsubscribeMailbox $mailbox, Preferences $preferences, SignupStats $stats): int
    {
        if (! $addresses->enabled()) {
            $this->line('Relève de la boîte de désinscription non configurée (LACRUE_UNSUBSCRIBE_IMAP_HOST, _USERNAME, _PASSWORD).');

            return self::SUCCESS;
        }

        $unsubscribed = 0;
        $manual = 0;
        foreach ($mailbox->messages() as $mail) {
            $result = $addresses->resolve($mail->recipients);
            $subscriber = $result['subscriber'];

            if ($subscriber !== null) {
                if ($subscriber->status === SubscriberStatus::Pending) {
                    $stats->increment('welcome_unsubscribes');
                }
                $preferences->unsubscribe($subscriber);
                $mailbox->delete($mail);
                $unsubscribed++;
            } elseif ($addresses->pointsToErased($mail->recipients)) {
                $mailbox->delete($mail); // adresse déjà effacée : rien à faire
            } else {
                $mailbox->markSeen($mail);
                $manual++;
            }
        }

        $this->info(($unsubscribed > 1 ? "{$unsubscribed} désinscriptions" : "{$unsubscribed} désinscription")
            .($manual > 0 ? ", {$manual} message".($manual > 1 ? 's' : '').' à regarder à la main' : '').'.');

        return self::SUCCESS;
    }
}
