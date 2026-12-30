<?php

declare(strict_types=1);

namespace Papyrus\Text;

use Papyrus\PapyrusException;

/**
 * The words and number formats of the languages in src/Text/languages/: one data file per
 * language, named by its code and read when it is first used. See docs/languages.md.
 *
 * @phpstan-type Language array{name: string, native: string, checked: bool, digits: string,
 *     formats: array<string, string>, unsure: list<string>, words: array<string, string|array{string, string}>}
 */
final class Languages
{
    private const string DIRECTORY = __DIR__.'/languages';

    /** @var array<string, Language> */
    private static array $loaded = [];

    /**
     * The data of a language tag such as "bn", "bn-BD" or "zh-TW".
     *
     * @return Language
     *
     * @throws PapyrusException for a language that has no file
     */
    public static function get(string $tag): array
    {
        $parts = explode('-', strtolower(str_replace('_', '-', trim($tag))));
        $code = $parts[0];
        // Chinese is written in two ways, which the tag tells by the script or by the region.
        if ($code === 'zh' && array_intersect($parts, ['hant', 'tw', 'hk', 'mo']) !== []) {
            $code = 'zh-hant';
        }
        if (isset(self::$loaded[$code])) {
            return self::$loaded[$code];
        }
        $file = self::DIRECTORY."/$code.php";
        if (preg_match('/^[a-z]{2,3}(-hant)?$/D', $code) !== 1 || ! is_file($file)) {
            throw new PapyrusException('Unknown language "'.mb_strimwidth(mb_scrub($tag, 'UTF-8'), 0, 40, '...', 'UTF-8').'": Papyrus has words for '.implode(', ', self::codes()).'.');
        }
        /** @var Language $data */
        $data = require $file;

        return self::$loaded[$code] = $data;
    }

    /** @return list<string> */
    public static function codes(): array
    {
        return array_map(static fn (string $file): string => basename($file, '.php'), glob(self::DIRECTORY.'/*.php') ?: []);
    }
}
