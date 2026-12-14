<?php

namespace App\Support;

class Slugger
{
    public static function transliterate(string $value): string
    {
        return transliterator_transliterate('Any-Latin; Latin-ASCII', $value) ?: $value;
    }

    public static function slug(string $value): string
    {
        $value = mb_strtolower($value, 'UTF-8');
        $value = self::transliterate($value);

        return trim((string) preg_replace('/[^a-z0-9]+/', '-', $value), '-');
    }
}
