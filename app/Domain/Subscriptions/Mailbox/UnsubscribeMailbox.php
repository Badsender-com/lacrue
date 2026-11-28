<?php

declare(strict_types=1);

namespace App\Domain\Subscriptions\Mailbox;

/** Boîte qui reçoit les désinscriptions par email (ADR 011). */
interface UnsubscribeMailbox
{
    /** @return iterable<IncomingMail> messages non lus */
    public function messages(): iterable;

    /** Message traité : supprimé, il contient l'adresse de l'expéditeur. */
    public function delete(IncomingMail $mail): void;

    /** Message non reconnu : marqué lu, laissé pour l'équipe. */
    public function markSeen(IncomingMail $mail): void;
}
