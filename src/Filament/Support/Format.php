<?php

namespace AlternativeAirlines\CloudflareKv\Filament\Support;

class Format
{
    /**
     * Human-readable size without the intl extension.
     */
    public static function bytes(int|float|null $bytes): ?string
    {
        if ($bytes === null) {
            return null;
        }

        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;

        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }

        return ($i === 0 ? (string) (int) $bytes : number_format($bytes, 1)).' '.$units[$i];
    }
}
