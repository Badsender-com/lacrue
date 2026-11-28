<?php

declare(strict_types=1);

namespace App\Domain\Subscriptions;

/**
 * Vérification par le DNS : un enregistrement MX, ou à défaut une adresse A ou AAAA
 * (RFC 5321, § 5.1). Un MX « nul » (RFC 7505, « . ») dit que le domaine refuse les emails.
 * En cas de panne du résolveur, on accepte : mieux vaut une adresse de trop qu'un refus à tort.
 */
final class DnsMailDomainChecker implements MailDomainChecker
{
    public function acceptsMail(string $domain): bool
    {
        $domain = rtrim(strtolower($domain), '.');
        if ($domain === '' || ! str_contains($domain, '.')) {
            return false;
        }
        $fqdn = $domain.'.';

        $hosts = [];
        if (@getmxrr($fqdn, $hosts)) {
            return ! ($hosts === ['.'] || $hosts === ['']);
        }

        $records = @dns_get_record($fqdn, DNS_A | DNS_AAAA);
        if ($records === false) {
            return true; // résolveur indisponible
        }

        return $records !== [];
    }
}
