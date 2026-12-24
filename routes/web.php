<?php

declare(strict_types=1);

use App\Domain\Images\ImageUrls;
use App\Http\Controllers\Admin\AdminChangesController;
use App\Http\Controllers\Admin\CategoryMappingController;
use App\Http\Controllers\Admin\ClickStatsController;
use App\Http\Controllers\Admin\DictionaryController as AdminDictionaryController;
use App\Http\Controllers\Admin\FeedbackController as AdminFeedbackController;
use App\Http\Controllers\Admin\FeedController as AdminFeedController;
use App\Http\Controllers\Admin\FeedStatusController;
use App\Http\Controllers\Admin\FollowUpController;
use App\Http\Controllers\Admin\MediaEditController;
use App\Http\Controllers\Admin\MediaReportsController;
use App\Http\Controllers\Admin\MediaSettingsController;
use App\Http\Controllers\Admin\OrganizationController;
use App\Http\Controllers\Admin\ProjectMessageController;
use App\Http\Controllers\Admin\SecurityController;
use App\Http\Controllers\Admin\SignupStatsController;
use App\Http\Controllers\Site\ClickController;
use App\Http\Controllers\Site\DictionaryController as SiteDictionaryController;
use App\Http\Controllers\Site\FeedbackController;
use App\Http\Controllers\Site\ImageController;
use App\Http\Controllers\Site\MediaDirectoryController;
use App\Http\Controllers\Site\PreferencesController;
use App\Http\Controllers\Site\PrivacyController;
use App\Http\Controllers\Site\ReconfirmController;
use App\Http\Controllers\Site\RuleController;
use App\Http\Controllers\Site\SignupController;
use App\Http\Controllers\Site\SitemapController;
use App\Http\Controllers\Site\SweegoWebhookController;
use App\Http\Controllers\Site\UnsubscribeController;
use App\Http\Controllers\Site\WelcomeController;
use App\Http\Middleware\RequireTwoFactor;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

// Pages publiques : ni session, ni cookie, ni jeton (règle « pas de profilage », ADR 009).
// L'inscription aussi : une erreur réaffiche le formulaire, sans redirection ni session.
Route::withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class, AddQueuedCookiesToResponse::class, EncryptCookies::class])
    ->group(function (): void {
        Route::get('/', [SignupController::class, 'show'])->name('home');
        // Socle de la refonte du site (T45b) : page de démonstration, seulement en local.
        if (app()->environment('local')) {
            Route::view('/_socle', 'public.socle');
        }
        Route::post('/inscription', [SignupController::class, 'store'])->middleware('throttle:signup')->name('signup.store');
        Route::get('/inscription/merci', [SignupController::class, 'thanks'])->name('signup.thanks');

        // Lettre de bienvenue (ADR 007) : lien signé vers une page, seul le bouton (POST) agit.
        $gone = fn () => response()->view('public.link-expired', [
            'title' => 'Cette inscription n’existe plus',
            'message' => 'Elle a déjà été effacée : désinscription, '.(int) config('lacrue.signup.pending_days', 7).' jours sans confirmation, ou longue pause sans nouvelle de vous.',
        ], 410);
        Route::middleware(['signed', 'throttle:30,1'])->group(function () use ($gone): void {
            Route::get('/inscription/confirmer/{subscriber}', [WelcomeController::class, 'showConfirm'])->name('signup.confirm')->missing($gone);
            Route::post('/inscription/confirmer/{subscriber}', [WelcomeController::class, 'confirm'])->missing($gone);
            Route::get('/inscription/rien-demande/{subscriber}', [WelcomeController::class, 'showDecline'])->name('signup.decline')->missing($gone);
            Route::post('/inscription/rien-demande/{subscriber}', [WelcomeController::class, 'decline'])->missing($gone);
        });
        // « Vous lisez toujours ? » (T36, ADR 018) : lien signé du bandeau ou du dernier message vers
        // une page, seul le bouton (POST) reconfirme et reprend les envois.
        Route::middleware(['signed', 'throttle:30,1'])->group(function (): void {
            $gone = fn () => ReconfirmController::gone();
            Route::get('/je-lis-toujours/{subscriber}', [ReconfirmController::class, 'show'])->whereNumber('subscriber')->name('reconfirm')->missing($gone);
            Route::post('/je-lis-toujours/{subscriber}', [ReconfirmController::class, 'confirm'])->whereNumber('subscriber')->missing($gone);
        });
        // Liens comptés des lettres (T25) : un nombre par média et par jour, rien sur la personne.
        Route::get('/r/{code}', ClickController::class)->where('code', '[A-Za-z0-9]{1,16}')->name('click');

        // Copies d'images servies par l'instance (T39, ADR 019) : mêmes adresses pour tous, rien de compté.
        // Pas de limite par IP : les messageries chargent les images de beaucoup de lecteurs depuis les mêmes serveurs.
        Route::get('/i/{hash}.{extension}', ImageController::class)
            ->where(['hash' => ImageUrls::HASH_PATTERN, 'extension' => 'jpg|png|webp|gif'])
            ->name('image');

        // Désinscription des éditions (T23) : POST en un clic (messageries, RFC 8058), page à bouton pour le lien visible.
        // Pas de limite par IP : les messageries envoient beaucoup de désinscriptions depuis les mêmes serveurs.
        $unsubscribed = fn () => response()->view('public.link-expired', ['title' => 'Cette adresse est déjà désinscrite', 'message' => 'Ce lien a déjà servi, ou l’adresse s’est inscrite de nouveau depuis : il ne fonctionne plus. Pour vous désinscrire, utilisez le lien “Me désinscrire” de la dernière lettre reçue.'], 410);
        Route::get('/desinscription/{subscriber}', [UnsubscribeController::class, 'show'])->middleware('signed')->name('unsubscribe')->missing($unsubscribed);
        Route::post('/desinscription/{subscriber}', [UnsubscribeController::class, 'unsubscribe'])->middleware('signed')->missing($unsubscribed);

        // Centre de préférences (T21) : la clé secrète de l'abonné donne accès, sans mot de passe.
        Route::prefix('/preferences/{key}')->where(['key' => '[0-9a-f]{64}'])->middleware('throttle:60,1')->name('preferences.')->group(function (): void {
            Route::get('/', [PreferencesController::class, 'show'])->name('show');
            Route::post('/', [PreferencesController::class, 'update'])->name('update');
            Route::post('/confirmer', [PreferencesController::class, 'confirm'])->name('confirm');
            // Lien « plus ou moins de ce média » de la lettre : page, puis bouton (les messageries ouvrent les liens).
            Route::get('/media/{media}', [PreferencesController::class, 'showMedia'])->whereNumber('media')->name('media');
            Route::post('/media/{media}', [PreferencesController::class, 'updateMedia'])->whereNumber('media');
            Route::post('/pause', [PreferencesController::class, 'pause'])->name('pause');
            Route::post('/reprendre', [PreferencesController::class, 'resume'])->name('resume');
            Route::post('/desinscription', [PreferencesController::class, 'unsubscribe'])->name('unsubscribe');
        });

        // Retours des testeurs (T27) : anonymes, rien ne relie une réponse à un abonné.
        Route::get('/retour', [FeedbackController::class, 'show'])->name('feedback.show');
        Route::post('/retour', [FeedbackController::class, 'store'])->middleware('throttle:feedback')->name('feedback.store');
        // Rebonds et plaintes (T35) : signature Sweego vérifiée dans le contrôleur, pas de jeton CSRF.
        Route::post('/webhooks/sweego', SweegoWebhookController::class)->name('webhooks.sweego');
        Route::get('/retour/merci', [FeedbackController::class, 'thanks'])->name('feedback.thanks');

        Route::get('/la-regle', RuleController::class)->name('rule');
        Route::get('/la-regle/mots', SiteDictionaryController::class)->name('rule.words');
        Route::get('/confidentialite', PrivacyController::class)->name('privacy');
        Route::get('/medias', [MediaDirectoryController::class, 'index'])->name('media.index');
        Route::get('/medias/{media:slug}', [MediaDirectoryController::class, 'show'])->name('media.show');
        Route::get('/sitemap.xml', [SitemapController::class, 'sitemap'])->name('sitemap');
        Route::get('/robots.txt', [SitemapController::class, 'robots'])->name('robots');
    });

// Administration (ADR 010) : comptes individuels, second facteur obligatoire. La connexion,
// le second facteur et le mot de passe passent par Fortify (/admin/login, /admin/user/…).
Route::prefix('admin')->name('admin.')->middleware(['throttle:120,1', 'auth'])->group(function (): void {
    Route::get('/securite', SecurityController::class)->name('security');
    Route::post('/securite/acces/{client}', [SecurityController::class, 'revoke'])->where('client', '[A-Za-z0-9-]{1,64}')->name('security.revoke');
    // Navigateurs de confiance (ADR 039) : en oublier un, ou tous.
    Route::post('/securite/navigateurs/{browser}', [SecurityController::class, 'forgetBrowser'])->whereNumber('browser')->name('security.browser.forget');
    Route::post('/securite/navigateurs', [SecurityController::class, 'forgetAllBrowsers'])->name('security.browsers.forget');
});
Route::prefix('admin')->name('admin.')->middleware(['throttle:120,1', 'auth', RequireTwoFactor::class])->group(function (): void {
    Route::redirect('/', '/admin/flux');
    Route::get('/flux', FeedStatusController::class)->name('feeds');
    Route::get('/suivi', [FollowUpController::class, 'index'])->name('follow-up');
    Route::get('/suivi/export.csv', [FollowUpController::class, 'export'])->name('follow-up.export');
    Route::post('/suivi/{media}', [FollowUpController::class, 'update'])->name('follow-up.update');
    Route::post('/suivi', [FollowUpController::class, 'store'])->name('follow-up.store');
    Route::post('/suivi/{media}/flux', [AdminFeedController::class, 'store'])->name('feeds.store');
    Route::post('/flux/{feed}', [AdminFeedController::class, 'update'])->name('feeds.update');
    Route::get('/journal', AdminChangesController::class)->name('changes');
    Route::get('/dictionnaire', [AdminDictionaryController::class, 'index'])->name('dictionary');
    Route::post('/dictionnaire', [AdminDictionaryController::class, 'update'])->name('dictionary.update');
    Route::get('/medias', [MediaSettingsController::class, 'index'])->name('media');
    Route::post('/medias', [MediaSettingsController::class, 'update'])->name('media.update');
    Route::get('/medias/{media}/modifier', [MediaEditController::class, 'edit'])->name('media.edit');
    Route::post('/medias/{media}/modifier', [MediaEditController::class, 'update'])->name('media.save');
    Route::get('/organisations', [OrganizationController::class, 'index'])->name('organizations');
    Route::post('/organisations', [OrganizationController::class, 'store'])->name('organizations.store');
    Route::post('/organisations/{organization}', [OrganizationController::class, 'update'])->whereNumber('organization')->name('organizations.update');
    Route::get('/inscriptions', SignupStatsController::class)->name('signups');
    Route::get('/clics', ClickStatsController::class)->name('clicks');
    Route::get('/rapports', MediaReportsController::class)->name('reports');
    Route::get('/retours', [AdminFeedbackController::class, 'index'])->name('feedback');
    Route::post('/retours/{feedback}/effacer', [AdminFeedbackController::class, 'destroy'])->name('feedback.destroy');
    Route::get('/mot', [ProjectMessageController::class, 'index'])->name('project-message');
    Route::post('/mot', [ProjectMessageController::class, 'publish'])->name('project-message.publish');
    Route::post('/mot/retirer', [ProjectMessageController::class, 'withdraw'])->name('project-message.withdraw');
    Route::get('/correspondances', [CategoryMappingController::class, 'index'])->name('mappings');
    Route::post('/correspondances', [CategoryMappingController::class, 'update'])->name('mappings.update');
    Route::post('/correspondances/media/{media}', [CategoryMappingController::class, 'validateMedia'])->name('mappings.media');
});
