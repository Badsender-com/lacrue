<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use TijsVerkoyen\CssToInlineStyles\CssToInlineStyles;

/**
 * Dernier message après la pause faute de réponse (T36, ADR 018) : il dit que les envois
 * s'arrêtent, comment les reprendre (page à bouton) et quand l'adresse sera effacée. Mêmes
 * en-têtes que les lettres (pas de pixel, désinscription en un clic), type « reconfirmation ».
 */
final class ReconfirmationPauseMail extends Mailable
{
    use Queueable;

    public function __construct(
        public readonly string $instanceName,
        public readonly string $resumeUrl,
        public readonly string $unsubscribeUrl,
        public readonly string $preferencesUrl,
        public readonly string $eraseOn,
        public readonly string $recipient,
        public readonly ?string $unsubscribeMail = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Vos lettres '.$this->instanceName.' sont en pause');
    }

    public function headers(): Headers
    {
        $headers = ['x-swg-dis-t-o' => 'yes'];
        if (config('lacrue.mail.campaign_headers', true)) {
            // Type de message, jamais l'abonné : repris dans le Feedback-ID par Sweego.
            $headers['x-campaign-id'] = 'reconfirmation';
            $headers['x-campaign-type'] = 'newsletter';
            $headers['x-campaign-tags'] = 'reconfirmation';
        }

        $unsubscribe = '<'.$this->unsubscribeUrl.'>';
        if ($this->unsubscribeMail !== null && $this->unsubscribeMail !== '') {
            $unsubscribe .= ', <mailto:'.$this->unsubscribeMail.'?subject='.rawurlencode('Désinscription').'>';
        }
        $headers['List-Unsubscribe'] = $unsubscribe;
        $headers['List-Unsubscribe-Post'] = 'List-Unsubscribe=One-Click';

        return new Headers(text: $headers);
    }

    public function content(): Content
    {
        return new Content(
            htmlString: $this->renderHtml(),
            text: 'mail.reconfirmation-pause-text',
            with: $this->templateData(),
        );
    }

    /**
     * Données des gabarits. Jamais le Mailable lui-même : une vue rend tout objet « Renderable »
     * qu'on lui passe, et le Mailable en est un.
     *
     * @return array<string, string>
     */
    public function templateData(): array
    {
        return [
            'instanceName' => $this->instanceName,
            'resumeUrl' => $this->resumeUrl,
            'unsubscribeUrl' => $this->unsubscribeUrl,
            'preferencesUrl' => $this->preferencesUrl,
            'eraseOn' => $this->eraseOn,
            'recipient' => $this->recipient,
        ];
    }

    /** HTML final, styles de la lettre mis en ligne. */
    public function renderHtml(): string
    {
        $html = view('mail.reconfirmation-pause', $this->templateData())->render();
        $css = (string) file_get_contents(resource_path('views/mail/edition.css'));

        return (new CssToInlineStyles)->convert($html, $css);
    }
}
