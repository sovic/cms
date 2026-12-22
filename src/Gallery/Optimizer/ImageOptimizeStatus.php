<?php

namespace Sovic\Cms\Gallery\Optimizer;

enum ImageOptimizeStatus: string
{
    /** smaller / resized file written */
    case Optimized = 'optimized';
    /** processed, but the result was not smaller enough, original kept */
    case NoSavings = 'no_savings';
    /** below min_filesize, not worth processing */
    case TooSmall = 'too_small';
    /** above max_filesize / max_pixels, skipped to protect memory */
    case TooLarge = 'too_large';
    /** not an image, animated, CMYK, ... original kept */
    case Unsupported = 'unsupported';
    case Failed = 'failed';

    /**
     * Final states mark the item as optimized, it is not picked again (unless forced).
     * TooLarge and Failed are retried, e.g. after raising the limits or fixing the storage.
     */
    public function isFinal(): bool
    {
        return match ($this) {
            self::Optimized, self::NoSavings, self::TooSmall, self::Unsupported => true,
            self::TooLarge, self::Failed => false,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Optimized => 'Optimalizováno',
            self::NoSavings => 'Bez úspory',
            self::TooSmall => 'Příliš malý',
            self::TooLarge => 'Příliš velký',
            self::Unsupported => 'Nepodporovaný',
            self::Failed => 'Chyba',
        };
    }
}
