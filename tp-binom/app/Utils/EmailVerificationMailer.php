<?php

declare(strict_types=1);

namespace App\Utils;

final class EmailVerificationMailer
{
    /** @var Config */
    private $config;

    public function __construct(Config $config)
    {
        $this->config = $config;
    }

    public function send(string $email, string $token): bool
    {
        $from = trim((string) $this->config->get('mail.from', ''));
        $appUrl = rtrim((string) $this->config->get('app.url', ''), '/');
        $validFrom = filter_var($from, FILTER_VALIDATE_EMAIL) !== false;
        $validAppUrl = filter_var($appUrl, FILTER_VALIDATE_URL) !== false
            && preg_match('#^https?://#i', $appUrl) === 1;

        if (!$validFrom || !$validAppUrl) {
            error_log('Email verification requires valid APP_URL and MAIL_FROM configuration.');
            return false;
        }

        $link = $appUrl . '/verifier-email/' . rawurlencode($token);
        $headers = ['From: ' . $from, 'Content-Type: text/plain; charset=UTF-8'];
        $sent = mail(
            $email,
            'Vérification de votre adresse e-mail',
            "Pour confirmer votre adresse e-mail, ouvrez ce lien :\n{$link}\n\n"
            . "Ce lien expire dans 60 minutes.",
            implode("\r\n", $headers)
        );

        if (!$sent) {
            error_log('Email verification message could not be delivered.');
        }

        return $sent;
    }
}