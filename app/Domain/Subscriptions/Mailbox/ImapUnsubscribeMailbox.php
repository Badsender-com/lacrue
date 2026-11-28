<?php

declare(strict_types=1);

namespace App\Domain\Subscriptions\Mailbox;

use Webklex\PHPIMAP\Client;
use Webklex\PHPIMAP\ClientManager;
use Webklex\PHPIMAP\Message;

/**
 * Relève IMAP de la boîte de désinscription (ADR 011), avec webklex/php-imap (IMAP en PHP, sans
 * extension). Connexion chiffrée, certificat vérifié ; réglages dans config/lacrue.php.
 */
final class ImapUnsubscribeMailbox implements UnsubscribeMailbox
{
    private ?Client $client = null;

    /** @param  array<string, mixed>  $settings */
    public function __construct(private readonly array $settings) {}

    public function messages(): iterable
    {
        $folder = $this->client()->getFolderByPath((string) ($this->settings['folder'] ?? 'INBOX'));
        if ($folder === null) {
            return [];
        }

        foreach ($folder->query()->unseen()->leaveUnread()->get() as $message) {
            yield new IncomingMail($message, self::recipientsOf($message));
        }
    }

    public function delete(IncomingMail $mail): void
    {
        if ($mail->ref instanceof Message) {
            $mail->ref->delete(expunge: true);
        }
    }

    public function markSeen(IncomingMail $mail): void
    {
        if ($mail->ref instanceof Message) {
            $mail->ref->setFlag('Seen');
        }
    }

    /**
     * Toutes les adresses de destination d'un message : To, Cc, et les en-têtes posés par le
     * serveur à la livraison (Delivered-To, X-Original-To, Envelope-To), où l'étiquette « + »
     * reste même si l'expéditeur l'a retirée de To.
     *
     * @return list<string>
     */
    public static function recipientsOf(Message $message): array
    {
        $addresses = [];
        foreach ([$message->getTo(), $message->getCc()] as $attribute) {
            foreach ($attribute->toArray() as $address) {
                $addresses[] = (string) ($address->mail ?? '');
            }
        }
        $header = $message->getHeader();
        foreach (['delivered_to', 'x_original_to', 'envelope_to'] as $name) {
            foreach ((array) $header?->get($name)->toArray() as $value) {
                if (is_string($value)) {
                    $addresses[] = trim($value, " <>\t");
                }
            }
        }

        return array_values(array_unique(array_filter(array_map('strtolower', $addresses))));
    }

    private function client(): Client
    {
        if ($this->client === null) {
            $this->client = (new ClientManager)->make([
                'host' => (string) $this->settings['host'],
                'port' => (int) ($this->settings['port'] ?? 993),
                'encryption' => (string) ($this->settings['encryption'] ?? 'ssl'),
                'validate_cert' => true,
                'username' => (string) ($this->settings['username'] ?? ''),
                'password' => (string) ($this->settings['password'] ?? ''),
                'protocol' => 'imap',
            ]);
            $this->client->connect();
        }

        return $this->client;
    }
}
