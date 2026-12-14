<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\Request;

/**
 * Query string como as URLs públicas sempre a interpretaram: sem espaços nas
 * pontas e com valor vazio igual a ausente. Parâmetros em lista são ignorados.
 */
final class QueryParams
{
    private const BLANK = '[\s\x{FEFF}\x{200B}\x{200E}]+';

    /**
     * @return array<string, string|null>
     */
    public static function all(Request $request): array
    {
        $params = [];

        foreach ($request->query->all() as $name => $value) {
            if (\is_string($value)) {
                $value = preg_replace('~^'.self::BLANK.'|'.self::BLANK.'$~u', '', $value) ?? trim($value);
                $params[$name] = '' === $value ? null : $value;
            }
        }

        return $params;
    }
}
