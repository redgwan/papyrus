<?php

declare(strict_types=1);

namespace Papyrus;

use Papyrus\Style\CounterFormat;
use Papyrus\Text\Languages;

/**
 * A part of a book, and its word in each language of src/Text/languages/.
 *
 *     BookWord::Chapter->in('bn')            // অধ্যায়
 *     BookWord::Chapter->numbered(1, 'bn')   // অধ্যায় ১
 */
enum BookWord: string
{
    case Volume = 'volume';
    case Part = 'part';
    case Chapter = 'chapter';
    case Section = 'section';
    case Appendix = 'appendix';
    case Annex = 'annex';
    case Figure = 'figure';
    case Table = 'table';
    case Note = 'note';
    case Page = 'page';
    case Contents = 'contents';
    case Foreword = 'foreword';
    case Preface = 'preface';
    case Introduction = 'introduction';
    case Dedication = 'dedication';
    case Acknowledgements = 'acknowledgements';
    case Conclusion = 'conclusion';
    case Bibliography = 'bibliography';
    case Glossary = 'glossary';
    case Index = 'index';

    /** Whether the word is written with a number, as in "Chapter 1" */
    public function takesNumber(): bool
    {
        return match ($this) {
            self::Volume, self::Part, self::Chapter, self::Section, self::Appendix,
            self::Annex, self::Figure, self::Table, self::Page, self::Note => true,
            default => false,
        };
    }

    /**
     * The word alone.
     *
     * @param  string  $language  A tag such as "bn" or "en-GB"
     *
     * @throws PapyrusException for an unknown language, or a word that its file leaves out
     */
    public function in(string $language): string
    {
        $entry = $this->entry($language);

        return is_array($entry) ? $entry[0] : trim(str_replace('{n}', '', $entry));
    }

    /**
     * The word with its number, in the order of the language.
     *
     * @param  string|null  $format  A counter style; null for the usual one of the language
     *
     * @throws PapyrusException as in(), for a word that takes no number, and for an unknown format
     */
    public function numbered(int $number, string $language, ?string $format = null): string
    {
        $pattern = $this->pattern($language);
        if ($format !== null) {
            CounterFormat::check($format);
        }

        return str_replace('{n}', CounterFormat::format($number, $format ?? $this->format($language)), $pattern);
    }

    /** @internal The word with "{n}" where the number stands */
    public function pattern(string $language): string
    {
        if (! $this->takesNumber()) {
            throw new PapyrusException("The word \"$this->value\" takes no number.");
        }
        $entry = $this->entry($language);

        return is_array($entry) ? $entry[1] : $entry;
    }

    /** @internal The number format that the language usually writes beside this word */
    public function format(string $language): string
    {
        $data = Languages::get($language);

        return $data['formats'][$this->value] ?? $data['digits'];
    }

    /** @return string|array{string, string} */
    private function entry(string $language): string|array
    {
        $data = Languages::get($language);

        return $data['words'][$this->value]
            ?? throw new PapyrusException("Papyrus has no word for \"$this->value\" in {$data['name']}; give your own, such as '... {n}'.");
    }
}
