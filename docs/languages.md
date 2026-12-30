# Adding or correcting a language

Papyrus writes words such as "Chapter" and "Appendix", and numbers beside them. Each language is one small text file in `src/Text/languages/`. You can change it without knowing PHP. All languages and their words are listed in [languages-table.md](languages-table.md).

If you would rather not change files, open an [issue with the language form](https://github.com/redgwan/papyrus/issues/new?template=language.yml) and we do the rest.

## Correct a word

1. Find the file of your language, named by its code: `bn.php` for Bangla, `de.php` for German.
2. Change the text between the quotes `'...'`. Keep the quotes, and the comma at the end of the line.
3. If you were unsure of no other word in the file, leave `'unsure'` as `[]`; otherwise list there the words still in doubt, such as `['annex', 'index']`.
4. Open a pull request. On GitHub you can do all of this in the browser with the pencil button on the file.

## Add a language

1. Copy `src/Text/languages/en.php` and give the copy your language's code of two or three small letters ([the list of codes](https://en.wikipedia.org/wiki/List_of_ISO_639_language_codes)): `sw.php` for Swahili. There is nothing to register anywhere else.
2. Fill in the entries:

| Entry | What to write |
|---|---|
| `name`, `native` | The language in English and in itself |
| `checked` | `false`. It becomes `true` when a reader has confirmed a page made with the words |
| `digits` | How numbers are usually printed: `decimal` for 1, 2, 3, or a list style such as `bengali` or `arabic-indic` |
| `formats` | Only where a word takes another kind of number, such as letters for appendices: `['appendix' => 'upper-alpha', 'annex' => 'upper-alpha']` |
| `unsure` | The words you are not sure of |
| `words` | One line for each word |

3. In `words`, write `{n}` where the number stands for the parts that are numbered: `'chapter' => 'Chapter {n}'`, `'chapter' => '{n}. Bölüm'`. Where the word on its own cannot be read off that pattern, write both: `'chapter' => ['章', '第{n}章']`. Contents, foreword and the other words without a number have no `{n}`.
4. Leave out a word you don't know. Don't guess.
5. Write the words from your own knowledge, a printed book or a dictionary. Do not copy the lists of other software (TeX babel, polyglossia, Typst and the like).

The names of letter styles are listed in [css-support.md](css-support.md#letters-and-signs-of-other-scripts). Letters that no style has yet belong in an issue.

## Check your file

If you have PHP and the project installed (`composer install`):

```bash
vendor/bin/phpunit --filter LanguagesTest   # says in plain words what is wrong
php tools/languages.php                     # updates the table
```

Without PHP, open the pull request anyway: the checks run there.
