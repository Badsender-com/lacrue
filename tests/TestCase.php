<?php

declare(strict_types=1);

namespace Tests;

use App\Domain\Network\HostResolver;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Pas de vraie résolution DNS dans les tests : tout hôte répond par une adresse publique
        // de documentation, sauf ceux qu'un test déclare explicitement (FakeHostResolver::$map).
        $this->app->instance(HostResolver::class, new FakeHostResolver);

        // Clés OAuth (Passport) propres aux tests, créées une fois en mémoire : jamais celles d'un poste.
        config(['passport.private_key' => self::oauthKeys()[0], 'passport.public_key' => self::oauthKeys()[1]]);
    }

    /** @return array{0: string, 1: string} */
    private static function oauthKeys(): array
    {
        static $keys = null;
        if ($keys === null) {
            $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
            openssl_pkey_export($key, $private);
            $keys = [(string) $private, (string) openssl_pkey_get_details($key)['key']];
        }

        return $keys;
    }
}
