<?php

namespace App\Support;

use HTMLPurifier;
use HTMLPurifier_Config;

class RichText
{
    private static ?HTMLPurifier $purifier = null;

    public static function render(?string $value): string
    {
        if (trim((string) $value) === '') {
            return '';
        }

        if (! static::purifierAvailable()) {
            return nl2br(htmlspecialchars(static::fallbackPlain($value), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8'));
        }

        return static::purifier()->purify($value);
    }

    public static function plain(?string $value): string
    {
        if (! static::purifierAvailable()) {
            return static::fallbackPlain($value);
        }

        $clean = static::render($value);
        $clean = preg_replace('/<(?:br|\/?(?:p|li|h[1-6]|blockquote|tr))\b[^>]*>/i', "\n", $clean) ?? $clean;

        return trim(html_entity_decode(strip_tags($clean), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    private static function purifierAvailable(): bool
    {
        return class_exists(HTMLPurifier::class) && class_exists(HTMLPurifier_Config::class);
    }

    private static function fallbackPlain(?string $value): string
    {
        $value = (string) $value;
        $value = preg_replace('/<(?:script|style)\b[^>]*>.*?<\/(?:script|style)>/is', '', $value) ?? $value;
        $value = preg_replace('/<(?:br|\/?(?:p|li|h[1-6]|blockquote|tr))\b[^>]*>/i', "\n", $value) ?? $value;

        return trim(html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    private static function purifier(): HTMLPurifier
    {
        if (static::$purifier) {
            return static::$purifier;
        }

        $config = HTMLPurifier_Config::createDefault();
        $config->set('HTML.Allowed', 'p,br,strong,em,u,s,ul,ol,li,h2,h3,h4,blockquote,a[href|title],sub,sup,table,thead,tbody,tr,th,td');
        $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true, 'tel' => true]);
        $config->set('AutoFormat.RemoveEmpty', true);
        $config->set('Cache.SerializerPath', storage_path('framework/cache'));
        static::$purifier = new HTMLPurifier($config);

        return static::$purifier;
    }
}
