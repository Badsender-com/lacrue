<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Admin\AdminJournal;
use App\Domain\Classification\Dictionary;
use App\Domain\Classification\DictionaryMatcher;
use App\Domain\Classification\DictionaryWords;
use App\Domain\Classification\RegionDirectory;
use App\Domain\Feeds\FeedFetcher;
use App\Domain\Feeds\FetchInterval;
use App\Domain\Feeds\FetchPolicy;
use App\Domain\Images\ImageCopier;
use App\Domain\Images\ImageDownloader;
use App\Domain\Images\ImageInspector;
use App\Domain\Images\ImageLibrary;
use App\Domain\Images\ImageSlimmer;
use App\Domain\Images\MetadataStripper;
use App\Domain\Mail\LinkBuilder;
use App\Domain\Mail\UtmLinkBuilder;
use App\Domain\Media\Subdivisions;
use App\Domain\Network\OutboundUrlGuard;
use App\Domain\Selection\DiversityPicker;
use App\Domain\Selection\Freshness;
use App\Domain\Subscriptions\DisposableDomains;
use App\Domain\Subscriptions\DnsMailDomainChecker;
use App\Domain\Subscriptions\FormToken;
use App\Domain\Subscriptions\Mailbox\ImapUnsubscribeMailbox;
use App\Domain\Subscriptions\Mailbox\UnsubscribeMailbox;
use App\Domain\Subscriptions\MailDomainChecker;
use App\Domain\Subscriptions\SignupBudget;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Laravel\Passport\Passport;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Fichiers de données de l'instance, lus une fois par requête ou commande.
        // OAuth du serveur MCP (ADR 015) : seul le code d'autorisation (avec PKCE) et son renouvellement servent ;
        // pas de connexion par code d'appareil.
        Passport::$deviceCodeGrantEnabled = false;

        // Journal des modifications : une instance par requête ou commande (ADR 014).
        $this->app->scoped(AdminJournal::class);
        // Dictionnaire : relu à chaque requête ou tâche (scoped), pour qu'un mot ajouté dans
        // l'administration ou par le serveur MCP serve aussitôt, même dans le worker (ADR 016).
        $this->app->scoped(Dictionary::class, fn (): Dictionary => Dictionary::fromFile((string) config('lacrue.data.dictionary'), DictionaryWords::fromDatabase(), DictionaryWords::exclusionsFromDatabase()));
        $this->app->scoped(DictionaryMatcher::class, fn ($app): DictionaryMatcher => new DictionaryMatcher($app->make(Dictionary::class)));
        // Lu une fois par requête ou par envoi : les réglages de chaque abonné en ont besoin (ADR 038).
        $this->app->singleton(Subdivisions::class, fn (): Subdivisions => new Subdivisions);
        $this->app->singleton(RegionDirectory::class, fn (): RegionDirectory => RegionDirectory::fromFile((string) config('lacrue.data.places')));

        $this->app->singleton(Freshness::class, fn (): Freshness => new Freshness(
            (array) config('lacrue.freshness.window_days'),
            (float) config('lacrue.freshness.half_life_hours'),
        ));

        $this->app->singleton(DiversityPicker::class, fn ($app): DiversityPicker => new DiversityPicker(
            $app->make(Freshness::class),
            (int) config('lacrue.selection.random_share_percent'),
            max(1, (int) config('lacrue.selection.priority_max_per_section')),
            (int) config('lacrue.selection.priority_letter_share_percent'),
        ));

        // Protections du formulaire d'inscription (T19).
        $this->app->singleton(FormToken::class, fn (): FormToken => new FormToken(
            (string) config('app.key'),
            (int) config('lacrue.signup.min_seconds'),
            (int) config('lacrue.signup.max_seconds'),
        ));
        // Plafond d'inscriptions de l'instance et jetons à usage unique (T46). Lu à chaque requête :
        // les tests changent la configuration.
        $this->app->bind(SignupBudget::class, fn (): SignupBudget => new SignupBudget(
            cache()->store(),
            max(1, (int) config('lacrue.signup.global_per_hour')),
            max(1, (int) config('lacrue.signup.global_per_day')),
            max(60, (int) config('lacrue.signup.max_seconds')),
        ));
        $this->app->singleton(DisposableDomains::class, fn (): DisposableDomains => DisposableDomains::fromFile((string) config('lacrue.data.disposable_domains')));
        $this->app->bind(MailDomainChecker::class, DnsMailDomainChecker::class);

        // Boîte de désinscription par email (ADR 011).
        $this->app->bind(UnsubscribeMailbox::class, fn (): UnsubscribeMailbox => new ImapUnsubscribeMailbox((array) config('lacrue.unsubscribe_mail.imap')));

        // Liens sortants par défaut : directs. Les liens comptés (RedirectLinkBuilder) ne servent qu'aux abonnés qui l'ont accepté (T25).
        $this->app->bind(LinkBuilder::class, fn (): LinkBuilder => new UtmLinkBuilder);

        // Relève adaptative (T40, ADR 021) : bornes et paliers lus dans la configuration à chaque usage.
        $this->app->bind(FetchPolicy::class, fn (): FetchPolicy => FetchPolicy::fromConfig());
        $this->app->bind(FetchInterval::class, fn ($app): FetchInterval => new FetchInterval($app->make(FetchPolicy::class)));

        $this->app->bind(FeedFetcher::class, fn ($app): FeedFetcher => new FeedFetcher(
            $app->make(Http::class),
            (string) config('lacrue.fetch.user_agent'),
            (int) config('lacrue.fetch.timeout'),
            (int) config('lacrue.fetch.connect_timeout'),
            (int) config('lacrue.fetch.max_redirects'),
            (int) config('lacrue.fetch.max_bytes'),
            $app->make(OutboundUrlGuard::class),
        ));

        // Images servies par l'instance (T39, ADR 019).
        $this->app->bind(ImageDownloader::class, fn ($app): ImageDownloader => new ImageDownloader(
            $app->make(Http::class),
            $app->make(OutboundUrlGuard::class),
            (string) config('lacrue.fetch.user_agent'),
            (int) config('lacrue.images.timeout'),
            (int) config('lacrue.images.connect_timeout'),
            (int) config('lacrue.images.max_redirects'),
            (int) config('lacrue.images.max_bytes'),
        ));
        $this->app->bind(ImageInspector::class, fn (): ImageInspector => new ImageInspector((int) config('lacrue.images.max_pixels')));
        $this->app->bind(ImageSlimmer::class, fn (): ImageSlimmer => new ImageSlimmer(
            new MetadataStripper,
            null,
            (int) config('lacrue.images.max_width'),
            (int) config('lacrue.images.jpeg_quality'),
            (int) config('lacrue.images.max_original_bytes'),
        ));
        $this->app->bind(ImageCopier::class, fn ($app): ImageCopier => new ImageCopier(
            $app->make(ImageDownloader::class),
            $app->make(ImageInspector::class),
            $app->make(ImageSlimmer::class),
            (int) config('lacrue.images.retry_after_hours'),
            (int) config('lacrue.images.max_attempts'),
        ));
        // Une instance par requête ou tâche : les copies trouvées sont gardées en mémoire le temps d'une passe.
        $this->app->scoped(ImageLibrary::class, fn (): ImageLibrary => new ImageLibrary((string) config('app.url')));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // En production, toutes les adresses écrites par l'application partent d'APP_URL, en https,
        // quel que soit l'en-tête Host reçu.
        if ($this->app->environment('production') && is_string(config('app.url')) && config('app.url') !== '') {
            URL::forceRootUrl((string) config('app.url'));
            URL::forceScheme('https');
        }

        // Inscriptions par adresse IP (T19), comptées dans le cache : l'adresse n'est pas gardée en base.
        RateLimiter::for('signup', fn (Request $request): array => [
            Limit::perMinute(max(1, (int) config('lacrue.signup.per_minute')))->by('minute|'.$request->ip()),
            Limit::perDay(max(1, (int) config('lacrue.signup.per_day')))->by('day|'.$request->ip()),
        ]);

        // Retours des testeurs (T27), comptés de même dans le cache.
        // Serveur MCP d'administration (ADR 015) : par compte.
        RateLimiter::for('mcp', fn (Request $request): Limit => Limit::perMinute(60)->by('mcp|'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        // OAuth du serveur MCP : jetons courts, renouvelables un mois, écran de consentement en français.
        Passport::tokensExpireIn(now()->addHour());
        Passport::refreshTokensExpireIn(now()->addDays(30));
        // Écran d'autorisation : seulement pour un compte au second facteur confirmé. Sans cet écran,
        // pas de jeton d'autorisation (auth_token) en session, donc pas d'approbation possible.
        Passport::authorizationView(fn (array $parameters): SymfonyResponse => ($parameters['user'] ?? null) instanceof User && $parameters['user']->two_factor_confirmed_at !== null
            ? response()->view('mcp.authorize', $parameters)
            : redirect()->route('admin.security'));

        RateLimiter::for('feedback', fn (Request $request): array => [
            Limit::perMinute(max(1, (int) config('lacrue.feedback.per_minute')))->by('feedback-minute|'.$request->ip()),
            Limit::perDay(max(1, (int) config('lacrue.feedback.per_day')))->by('feedback-day|'.$request->ip()),
        ]);

        // Débit d'envoi des éditions par la file (T22), pour ménager le relais SMTP.
        RateLimiter::for('editions', fn (): Limit => Limit::perMinute(max(1, (int) config('lacrue.send.per_minute'))));
    }
}
