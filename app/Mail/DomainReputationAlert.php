<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/**
 * Alerte aux comptes d'administration (T37, ADR 047) : domaines entrés sur une liste de spam
 * ou d'hameçonnage pendant la passe, et ceux qui en sont sortis, pour que l'équipe prévienne
 * le média. Texte seul, sans pixel (comme les lettres).
 */
final class DomainReputationAlert extends Mailable
{
    use Queueable;

    /**
     * @param  list<array{domain: string, lists: list<string>, media: ?string, mediaUrl: ?string, editUrl: ?string}>  $listed
     * @param  list<array{domain: string, lists: list<string>, media: ?string, mediaUrl: ?string, editUrl: ?string}>  $cleared
     */
    public function __construct(
        public readonly string $instanceName,
        public readonly array $listed,
        public readonly array $cleared,
        public readonly string $feedsUrl,
    ) {}

    public function envelope(): Envelope
    {
        $subject = $this->listed !== []
            ? (count($this->listed) === 1 ? 'Domaine inscrit sur une liste de spam : '.$this->listed[0]['domain'] : count($this->listed).' domaines inscrits sur une liste de spam')
            : (count($this->cleared) === 1 ? 'Domaine sorti des listes de spam : '.$this->cleared[0]['domain'] : count($this->cleared).' domaines sortis des listes de spam');

        return new Envelope(subject: '['.$this->instanceName.'] '.$subject);
    }

    public function headers(): Headers
    {
        return new Headers(text: ['x-swg-dis-t-o' => 'yes']);
    }

    public function content(): Content
    {
        return new Content(text: 'mail.domain-reputation-alert', with: [
            'instanceName' => $this->instanceName,
            'listed' => $this->listed,
            'cleared' => $this->cleared,
            'feedsUrl' => $this->feedsUrl,
        ]);
    }
}
