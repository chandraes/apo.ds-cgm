<?php

namespace App\Services;

class TelegramMessage
{
    /** @return list<string> */
    public static function parts(string $text): array
    {
        if (mb_strlen($text) <= 4096) {
            return [$text];
        }

        $parts = [];
        while (mb_strlen($text) > 4070) {
            $chunk = mb_substr($text, 0, 4070);
            $line = mb_strrpos($chunk, "\n");
            $length = $line !== false && $line > 2000 ? $line + 1 : 4070;
            $parts[] = mb_substr($text, 0, $length);
            $text = mb_substr($text, $length);
        }
        $parts[] = $text;
        $count = count($parts);
        foreach ($parts as $index => $part) {
            $parts[$index] = '['.($index + 1).'/'.$count."]\n".$part;
        }

        return $parts;
    }
}
