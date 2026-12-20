<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Tests\TestCase;

uses(TestCase::class);

it('exige STARTTLS vers le relais quand la configuration le demande (T46)', function (): void {
    config(['mail.mailers.smtp.require_tls' => true, 'mail.mailers.smtp.host' => 'relais.example', 'mail.mailers.smtp.port' => 2525]);
    $transport = Mail::mailer('smtp')->getSymfonyTransport();

    expect($transport)->toBeInstanceOf(EsmtpTransport::class)
        ->and((fn () => $this->requireTls)->call($transport))->toBeTrue();
});
