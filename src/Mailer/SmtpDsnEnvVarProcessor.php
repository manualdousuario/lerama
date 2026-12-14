<?php

namespace App\Mailer;

use Symfony\Component\DependencyInjection\EnvVarProcessorInterface;
use Symfony\Component\DependencyInjection\Exception\EnvNotFoundException;

/**
 * %env(smtp_dsn:MAILER_DSN)%: usa MAILER_DSN se estiver definida; senão monta
 * a DSN com as variáveis SMTP_* que as instalações existentes já têm.
 */
final class SmtpDsnEnvVarProcessor implements EnvVarProcessorInterface
{
    public function getEnv(string $prefix, string $name, \Closure $getEnv): string
    {
        $read = static function (string $name) use ($getEnv): string {
            try {
                return (string) $getEnv($name);
            } catch (EnvNotFoundException) {
                return '';
            }
        };

        if ('' !== $dsn = $read($name)) {
            return $dsn;
        }

        $host = $read('SMTP_HOST');

        // MAIL_MAILER=log|array era o jeito de desligar o envio na 4.x.
        if ('' === $host || !\in_array($read('MAIL_MAILER'), ['', 'smtp'], true)) {
            return 'null://null';
        }

        $port = (int) ($read('SMTP_PORT') ?: 587);
        $user = $read('SMTP_USERNAME');
        $password = $read('SMTP_PASSWORD');

        // Na 587 a conexão começa em texto e sobe para TLS por STARTTLS.
        $implicitTls = 465 === $port || ('ssl' === strtolower($read('SMTP_SECURE')) && 587 !== $port);

        $credentials = '' === $user ? '' : rawurlencode($user).('' === $password ? '' : ':'.rawurlencode($password)).'@';

        return \sprintf('%s://%s%s:%d', $implicitTls ? 'smtps' : 'smtp', $credentials, $host, $port);
    }

    public static function getProvidedTypes(): array
    {
        return ['smtp_dsn' => 'string'];
    }
}
