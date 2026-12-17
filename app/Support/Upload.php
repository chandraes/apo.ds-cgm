<?php

namespace App\Support;

final class Upload
{
    private const LIMITS = ['logo' => 2048, 'favicon' => 512, 'image' => 5120, 'payment' => 5120, 'pdf' => 10240];

    public static function rule(string $type, bool $required = true): string
    {
        $formats = match ($type) {
            'logo', 'image' => 'image|mimes:jpeg,png',
            'favicon' => 'mimetypes:image/png,image/x-icon,image/vnd.microsoft.icon|extensions:png,ico',
            'payment' => 'mimes:pdf,jpeg,png',
            'pdf' => 'mimes:pdf|extensions:pdf',
        };

        return ($required ? 'required' : 'nullable').'|file|'.$formats.'|max:'.self::LIMITS[$type];
    }

    public static function limit(string $type): string
    {
        $kb = self::LIMITS[$type];

        return $kb < 1024 ? "$kb KB" : ($kb / 1024).' MB';
    }
}
