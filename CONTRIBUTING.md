# Contributing

Papyrus is in development and has no release yet. The most useful help at the moment is **checking or adding a language**. You don't need to know PHP for that.

## Languages

Papyrus writes numbers, letters and words in many languages: ১, ২, ৩ for page numbers, ক, খ, গ for an appendix, অধ্যায় ১ above a chapter. The people who build it can read only a few of these languages.

| What | State |
|---|---|
| Text: joined letters, marks, line breaks | Works for the scripts in the [README](README.md#at-a-glance). A reader has checked Bangla. |
| Letters for counting, such as ক, খ, গ | Built. A reader has checked the Bangla letters. |
| Words for the parts of a book, such as "Chapter" and "Appendix" | Built for 32 languages ([table](docs/languages-table.md)). A reader has checked the Bangla words. |

### Tell us about a language

Open an [issue with the language form](https://github.com/redgwan/papyrus/issues/new?template=language.yml). It asks for:

1. **Digits and letters** used for counting, in order, and any letters that are left out.
2. **Words** for chapter, part, appendix, figure, table, contents and so on, as printed books use them.
3. **Word order**, for example "Chapter 1" or "第1章".
4. **A source** if you have one: a printed book, a school grammar, a style guide.

Part of the list is fine too, and so is a single correction. If printed books in your language differ, say which form is more common.

You can also change the file of your language yourself: [docs/languages.md](docs/languages.md) says how, step by step.

### What happens then

We add it with a test and show you a page made with it. When you confirm that it looks right, it is merged, and the documentation lists the language as checked by a reader. Your name is mentioned only if you want that.

A script that needs new shaping rules or a font takes longer; please open the issue anyway.

## Code

- **Ask first.** Open an issue before a larger change, because much of the [plan](docs/tasks.md) is already being worked on.
- **Tests:** every change needs one that fails without it. `composer test` runs them; see [docs/testing.md](docs/testing.md).
- **How it fits together:** see [docs/architecture.md](docs/architecture.md).
- **Licence:** you agree that your contribution is published under the [MIT license](LICENSE). Send only work that is your own. Don't copy code or word lists from other projects, above all not from GPL, LGPL or AGPL projects such as mPDF.

## Security

Please don't describe a security problem in a public issue. Open an issue that only says you have found one, and we will agree on a private way to send the details.
