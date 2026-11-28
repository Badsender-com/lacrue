<?php

declare(strict_types=1);

use App\Domain\Subscriptions\Mailbox\ImapUnsubscribeMailbox;
use App\Domain\Subscriptions\Mailbox\IncomingMail;
use App\Domain\Subscriptions\Mailbox\UnsubscribeMailbox;
use App\Domain\Subscriptions\UnsubscribeMail;
use App\Enums\Frequency;
use App\Enums\SubscriberStatus;
use App\Enums\ThemeSource;
use App\Mail\EditionMail;
use App\Models\Article;
use App\Models\Media;
use App\Models\Subscriber;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Webklex\PHPIMAP\Message;

uses(RefreshDatabase::class);

afterEach(fn () => Carbon::setTestNow());

/** Boîte factice : des messages en mémoire, ce qui a été supprimé ou marqué lu. */
final class FakeUnsubscribeMailbox implements UnsubscribeMailbox
{
    /** @var list<IncomingMail> */
    public array $messages = [];

    /** @var list<string> */
    public array $deleted = [];

    /** @var list<string> */
    public array $seen = [];

    public function add(string $id, string ...$recipients): void
    {
        $this->messages[] = new IncomingMail($id, array_values($recipients));
    }

    public function messages(): iterable
    {
        return $this->messages;
    }

    public function delete(IncomingMail $mail): void
    {
        $this->deleted[] = (string) $mail->ref;
    }

    public function markSeen(IncomingMail $mail): void
    {
        $this->seen[] = (string) $mail->ref;
    }
}

beforeEach(function (): void {
    // Données de départ datées d'avant les envois testés, quelle que soit la date réelle du jour.
    Carbon::setTestNow('2026-11-01 12:00:00');
    config(['lacrue.unsubscribe_mail.address' => 'lacrue-unsub@lacrue.media', 'lacrue.unsubscribe_mail.imap.host' => 'imap.example', 'lacrue.unsubscribe_mail.imap.username' => 'boite', 'lacrue.unsubscribe_mail.imap.password' => 'secret-de-test']);
    $this->mailbox = new FakeUnsubscribeMailbox;
    $this->app->instance(UnsubscribeMailbox::class, $this->mailbox);
    $this->subscriber = Subscriber::create(['email' => 'lectrice@exemple.fr', 'status' => SubscriberStatus::Active, 'preferences_key' => str_repeat('ab', 32), 'subscribed_at' => '2026-11-01', 'confirmed_at' => '2026-11-01']);
    $this->subscriber->preferences()->create(['frequency' => Frequency::Daily, 'send_times' => ['07:00'], 'themes' => ['sante'], 'countries' => [], 'regions' => [], 'formats' => [], 'max_items' => 20]);
});

describe('l’adresse de désinscription personnelle', function (): void {
    it('porte le numéro et une empreinte, sur le domaine de la boîte', function (): void {
        $address = app(UnsubscribeMail::class)->addressFor($this->subscriber);

        expect($address)->toMatch('/^lacrue-unsub\+'.$this->subscriber->id.'\.[0-9a-f]{16}@lacrue\.media$/')
            ->and($address)->not->toContain('lectrice');
    });

    it('n’est proposée que si la relève IMAP est entièrement configurée', function (string $missing): void {
        config(['lacrue.unsubscribe_mail.imap.'.$missing => '']);

        expect(app(UnsubscribeMail::class)->addressFor($this->subscriber))->toBeNull();
    })->with(['host', 'username', 'password']);

    it('est dans l’en-tête List-Unsubscribe de chaque lettre, à côté du lien', function (): void {
        Mail::fake();
        $media = Media::create(['slug' => 'basta', 'name' => 'Basta!', 'website_url' => 'https://basta.example/', 'follow_status' => 'included', 'country' => 'FR']);
        $feed = $media->feeds()->create(['url' => 'https://basta.example/feed']);
        $a = Article::create(['media_id' => $media->id, 'feed_id' => $feed->id, 'guid' => 'a', 'url' => 'https://basta.example/a', 'title' => 'Titre', 'published_at' => '2026-11-23 05:00:00', 'first_seen_at' => '2026-11-23 05:10:00']);
        $a->themes()->create(['theme' => 'sante', 'source' => ThemeSource::MediaDefault, 'weight' => 1]);
        Carbon::setTestNow('2026-11-23 06:00:00');

        $this->artisan('lacrue:send-due');

        $expected = app(UnsubscribeMail::class)->addressFor($this->subscriber);
        Mail::assertSent(EditionMail::class, fn (EditionMail $m): bool => str_contains($m->headers()->text['List-Unsubscribe'], '<mailto:'.$expected.'?subject='));
        Carbon::setTestNow();
    });
});

describe('la relève de la boîte', function (): void {
    it('efface l’abonné désigné par l’adresse, puis supprime le message', function (): void {
        $this->mailbox->add('m1', app(UnsubscribeMail::class)->addressFor($this->subscriber));

        $this->artisan('lacrue:process-unsubscribe-mail')->expectsOutputToContain('1 désinscription')->assertSuccessful();

        expect(Subscriber::count())->toBe(0)
            ->and($this->mailbox->deleted)->toBe(['m1']);
    });

    it('trouve l’adresse dans n’importe quel destinataire, sans tenir compte de la casse', function (): void {
        $address = strtoupper(app(UnsubscribeMail::class)->addressFor($this->subscriber));
        $this->mailbox->add('m1', 'autre@exemple.fr', $address);

        $this->artisan('lacrue:process-unsubscribe-mail')->assertSuccessful();

        expect(Subscriber::count())->toBe(0);
    });

    it('compte une désinscription depuis la lettre de bienvenue pour une inscription en attente', function (): void {
        $this->subscriber->update(['status' => SubscriberStatus::Pending, 'confirmed_at' => null]);
        $this->mailbox->add('m1', app(UnsubscribeMail::class)->addressFor($this->subscriber));

        $this->artisan('lacrue:process-unsubscribe-mail')->assertSuccessful();

        expect(DB::table('signup_stats')->value('welcome_unsubscribes'))->toBe(1);
    });

    it('refuse une empreinte fausse ou une autre boîte, et laisse le message pour l’équipe', function (string $address): void {
        $this->mailbox->add('m1', $address);

        $this->artisan('lacrue:process-unsubscribe-mail')->expectsOutputToContain('1 message à regarder à la main')->assertSuccessful();

        expect(Subscriber::count())->toBe(1)
            ->and($this->mailbox->deleted)->toBe([])
            ->and($this->mailbox->seen)->toBe(['m1']);
    })->with([
        'empreinte fausse' => [fn () => 'lacrue-unsub+'.test()->subscriber->id.'.0000000000000000@lacrue.media'],
        'sans étiquette' => ['lacrue-unsub@lacrue.media'],
        'autre domaine' => [fn () => str_replace('@lacrue.media', '@ailleurs.example', app(UnsubscribeMail::class)->addressFor(test()->subscriber))],
    ]);

    it('supprime sans bruit le message d’une adresse déjà effacée', function (): void {
        $address = app(UnsubscribeMail::class)->addressFor($this->subscriber);
        $this->subscriber->delete();
        $this->mailbox->add('m1', $address);

        $this->artisan('lacrue:process-unsubscribe-mail')->assertSuccessful();

        expect($this->mailbox->deleted)->toBe(['m1']);
    });

    it('ne dit rien de la boîte ni des adresses dans sa sortie', function (): void {
        $this->mailbox->add('m1', app(UnsubscribeMail::class)->addressFor($this->subscriber));

        $this->artisan('lacrue:process-unsubscribe-mail')->doesntExpectOutputToContain('lectrice')->doesntExpectOutputToContain('lacrue-unsub+')->assertSuccessful();
    });

    it('ne fait rien si la relève n’est pas configurée', function (): void {
        config(['lacrue.unsubscribe_mail.imap.host' => '']);
        $this->mailbox->add('m1', 'x@y');

        $this->artisan('lacrue:process-unsubscribe-mail')->expectsOutputToContain('non configurée')->assertSuccessful();

        expect($this->mailbox->deleted)->toBe([])->and($this->mailbox->seen)->toBe([]);
    });

    it('est planifiée toutes les heures', function (): void {
        $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'lacrue:process-unsubscribe-mail'));

        expect($event?->expression)->toBe('0 * * * *');
    });
});

it('lit tous les destinataires d’un message réel : To, Cc, Delivered-To, X-Original-To', function (): void {
    $raw = "Delivered-To: lacrue-unsub+12.abcdef0123456789@lacrue.media\r\nX-Original-To: Lacrue-Unsub+12.ABCDEF0123456789@lacrue.media\r\nFrom: <lectrice@exemple.fr>\r\nTo: Équipe <contact@lacrue.media>\r\nCc: autre@exemple.fr\r\nSubject: Désinscription\r\nMessage-ID: <x@y>\r\nDate: Sat, 21 Nov 2026 20:00:00 +0000\r\n\r\nunsubscribe\r\n";

    expect(ImapUnsubscribeMailbox::recipientsOf(Message::fromString($raw)))
        ->toEqualCanonicalizing(['contact@lacrue.media', 'autre@exemple.fr', 'lacrue-unsub+12.abcdef0123456789@lacrue.media']);
});
