<?php

namespace App\Tests\Unit;

use App\Mailer\SmtpDsnEnvVarProcessor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Exception\EnvNotFoundException;
use Symfony\Component\Mailer\Transport;

final class SmtpDsnEnvVarProcessorTest extends TestCase
{
    /**
     * @param array<string, string> $env
     */
    #[DataProvider('environments')]
    public function testDsn(array $env, string $expected): void
    {
        $dsn = (new SmtpDsnEnvVarProcessor())->getEnv('smtp_dsn', 'MAILER_DSN', static fn (string $name): string => $env[$name] ?? throw new EnvNotFoundException($name));

        self::assertSame($expected, $dsn);
        Transport::fromDsn($dsn);
    }

    public static function environments(): iterable
    {
        yield 'sem SMTP' => [[], 'null://null'];
        yield 'MAILER_DSN vence' => [['MAILER_DSN' => 'smtp://x:25', 'SMTP_HOST' => 'y'], 'smtp://x:25'];
        yield 'senha com símbolos' => [['SMTP_HOST' => 'mail', 'SMTP_USERNAME' => 'a@b.c', 'SMTP_PASSWORD' => 'p@:/#'], 'smtp://a%40b.c:p%40%3A%2F%23@mail:587'];
        yield 'TLS implícito' => [['SMTP_HOST' => 'mail', 'SMTP_PORT' => '465'], 'smtps://mail:465'];
        yield 'envio desligado' => [['SMTP_HOST' => 'mail', 'MAIL_MAILER' => 'log'], 'null://null'];
    }
}
