<?php

declare(strict_types=1);

use App\Domain\Reputation\DnsLookup;
use App\Domain\Reputation\DomainChecker;
use App\Domain\Reputation\DomainNames;
use App\Domain\Reputation\ListAnswer;
use App\Domain\Reputation\ReputationList;
use Tests\TestCase;

uses(TestCase::class);

/** Réponses DNS données à l'avance ; un nom absent n'existe pas, null : panne. */
function fakeDns(array $answers): DnsLookup
{
    return new class($answers) extends DnsLookup
    {
        /** @var list<string> */
        public array $asked = [];

        public function __construct(private array $answers) {}

        public function a(string $name): ?array
        {
            $this->asked[] = $name;

            return array_key_exists($name, $this->answers) ? $this->answers[$name] : [];
        }
    };
}

describe('noms à vérifier', function (): void {
    it('prend l’hôte sans www, en minuscules', function (?string $url, ?string $host): void {
        expect(DomainNames::fromUrl($url))->toBe($host);
    })->with([
        ['https://www.Reporterre.net/article', 'reporterre.net'],
        ['https://blog.exemple.fr./a', 'blog.exemple.fr'],
        ['https://médiapart.fr/', 'xn--mdiapart-b1a.fr'],
        ['https://127.0.0.1/a', null],
        ['https://[::1]/a', null],
        ['pas une adresse', null],
        [null, null],
    ]);

    it('interroge l’hôte, son parent et le domaine, trois noms au plus', function (): void {
        expect(DomainNames::candidates('exemple.fr'))->toBe(['exemple.fr'])
            ->and(DomainNames::candidates('blog.exemple.fr'))->toBe(['blog.exemple.fr', 'exemple.fr'])
            ->and(DomainNames::candidates('a.b.c.exemple.fr'))->toBe(['a.b.c.exemple.fr', 'b.c.exemple.fr', 'exemple.fr']);
    });
});

describe('réponses des listes', function (): void {
    it('lit les codes de Spamhaus DBL, refus compris', function (?array $ips, ListAnswer $answer): void {
        expect(ReputationList::named('spamhaus-dbl')->interpret($ips))->toBe($answer);
    })->with([
        'domaine de test' => [['127.0.1.2'], ListAnswer::Listed],
        'domaine légitime détourné' => [['127.0.1.105'], ListAnswer::Listed],
        'absent' => [[], ListAnswer::Clean],
        'résolveur public refusé' => [['127.255.255.254'], ListAnswer::Unknown],
        'quota dépassé' => [['127.255.255.255'], ListAnswer::Unknown],
        'réponse réécrite' => [['93.184.215.14'], ListAnswer::Unknown],
        'panne DNS' => [null, ListAnswer::Unknown],
    ]);

    it('lit les masques de SURBL et d’URIBL, sans compter la liste grise', function (string $list, array $ips, ListAnswer $answer): void {
        expect(ReputationList::named($list)->interpret($ips))->toBe($answer);
    })->with([
        ['surbl', ['127.0.0.254'], ListAnswer::Listed],
        ['surbl', ['127.0.0.1'], ListAnswer::Unknown],
        ['uribl', ['127.0.0.14'], ListAnswer::Listed],
        ['uribl', ['127.0.0.2'], ListAnswer::Listed],
        ['uribl', ['127.0.0.4'], ListAnswer::Clean],
        ['uribl', ['127.0.0.1'], ListAnswer::Unknown],
    ]);
});

describe('vérification d’un domaine', function (): void {
    it('dit quelles listes inscrivent le domaine ou son parent', function (): void {
        $dns = fakeDns(['exemple.fr.multi.surbl.org' => ['127.0.0.8']]);
        $checker = new DomainChecker($dns, [ReputationList::named('spamhaus-dbl'), ReputationList::named('surbl')]);

        $verdict = $checker->check('blog.exemple.fr');

        expect($verdict->listedOn)->toBe(['surbl'])->and($verdict->complete())->toBeTrue()
            ->and($dns->asked)->toContain('blog.exemple.fr.dbl.spamhaus.org', 'exemple.fr.dbl.spamhaus.org', 'blog.exemple.fr.multi.surbl.org');
    });

    it('distingue un domaine sain d’une liste qui n’a pas répondu', function (): void {
        $checker = new DomainChecker(fakeDns(['sain.fr.dbl.spamhaus.org' => ['127.255.255.254']]), [ReputationList::named('spamhaus-dbl'), ReputationList::named('uribl')]);

        $verdict = $checker->check('sain.fr');

        expect($verdict->listedOn)->toBe([])->and($verdict->unknown)->toBe(['spamhaus-dbl']);
    });

    it('ne fait rien sans liste configurée', function (): void {
        config(['lacrue.reputation.lists' => []]);

        expect(DomainChecker::fromConfig(new DnsLookup)->enabled())->toBeFalse();
    });
});
