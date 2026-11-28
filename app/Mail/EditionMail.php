<?php

declare(strict_types=1);

namespace App\Mail;

use App\Domain\Mail\EditionView;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use TijsVerkoyen\CssToInlineStyles\CssToInlineStyles;

/** Une édition de la lettre : HTML (styles mis en ligne) et version texte. */
final class EditionMail extends Mailable
{
    use Queueable;

    /**
     * @param  string  $rubricStyle  « a » : trait devant le nom de rubrique (retenu) ; « b » : nom surligné, non rendu par Gmail
     */
    public function __construct(
        public readonly EditionView $edition,
        public readonly string $rubricStyle = 'a',
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->edition->subject);
    }

    /**
     * En-têtes (ADR 006, T23) : désinscription en un clic (RFC 2369 et 8058), expiration à
     * l'envoi suivant, en-têtes Sweego (pas de pixel, classement, Feedback-ID par type de lettre). Rien qui identifie
     * l'abonné dans les en-têtes « x- ».
     */
    public function headers(): Headers
    {
        $headers = ['x-swg-dis-t-o' => 'yes'];

        if (config('lacrue.mail.campaign_headers', true)) {
            // Type de lettre, jamais l'abonné ni l'envoi : Sweego reprend x-campaign-id dans le
            // premier champ du Feedback-ID, lu par la boucle de plainte de Gmail.
            $kind = $this->edition->welcome ? 'bienvenue' : 'edition';
            $headers['x-campaign-id'] = $kind;
            $headers['x-campaign-type'] = 'newsletter';
            $headers['x-campaign-tags'] = $kind;
        }

        $unsubscribe = '<'.$this->edition->urls->unsubscribe.'>';
        $mailto = $this->edition->urls->unsubscribeMail;
        if ($mailto !== null && $mailto !== '') {
            $unsubscribe .= ', <mailto:'.$mailto.'?subject='.rawurlencode('Désinscription').'>';
        }
        $headers['List-Unsubscribe'] = $unsubscribe;
        $headers['List-Unsubscribe-Post'] = 'List-Unsubscribe=One-Click';

        if ($this->edition->expiresAt !== null) {
            $headers['Expires'] = $this->edition->expiresAt->setTimezone(new \DateTimeZone('UTC'))->format('D, d M Y H:i:s O');
        }

        return new Headers(text: $headers);
    }

    public function content(): Content
    {
        return new Content(
            htmlString: self::renderHtml($this->edition, $this->rubricStyle),
            text: 'mail.edition-text',
            with: ['view' => $this->edition],
        );
    }

    /** HTML final : le gabarit rendu, puis ses styles mis en ligne sur chaque élément. */
    public static function renderHtml(EditionView $view, string $rubricStyle = 'a'): string
    {
        $html = view('mail.edition', ['view' => $view, 'rubricStyle' => $rubricStyle])->render();
        $css = (string) file_get_contents(resource_path('views/mail/edition.css'));

        $html = (new CssToInlineStyles)->convert($html, $css);

        // Sans l'indentation entre balises, pour rester loin des 102 Ko au-delà desquels Gmail
        // coupe la lettre (30 articles au plus).
        return (string) preg_replace('/>\s*\n\s*</', '><', $html);
    }
}
