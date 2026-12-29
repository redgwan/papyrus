# 0015 Importing existing PDFs

- Status: Proposed
- Date: 2026-12-29
- Review: needed before release: a new parser of untrusted input

## Context

Merge, letterhead and watermark need pages of files that someone else made. Those files are untrusted. php-pdf 1.30.2 (MIT), which our PDF layer is copied from, has a reader and a merger that were not copied in Phase 1. Reading its source showed that it has no limit on what a stream may unpack to, on the number of objects or values, or on nesting; that it copies whatever a page refers to; and that in a hybrid file a "free" table entry hides the entry of the cross-reference stream in the same section.

## Decision

`Papyrus\Import` reads files. Its parser, filters and cross-reference reading are adapted from php-pdf with limits added; the copier, links and page handling are our own. Nothing is repaired: a file whose cross-reference is wrong is refused. Only a stream's `/Length` is worked around, and junk before the header.

**Nothing comes in unless a page needs it to be drawn.** A new file is written; the old one is never appended to. From a page come its content and the resources that its content names; the same holds for each form, tiling pattern, Type 3 font and soft mask on the way, because files often give all pages one resource dictionary. Every name in the content counts, whatever operator takes it, so the list errs towards keeping. Where content cannot be unpacked, everything it could use is kept, with a warning. Wherever they are met, actions, annotations, file specifications, embedded files, streams kept in other files, PostScript and page tree nodes are replaced by null, and private entries (metadata, piece information, dates) are left out of every dictionary. Links are not copied but made anew, only to `http`, `https`, `mailto`, `tel` and places within the pages taken. Every packed stream is unpacked against the limits before it is passed on, so that no bomb reaches the reader of the new file; the size that JPEG and JPEG 2000 data declare counts too.

**A layer that is off stays unseen.** Layers cannot be carried over, so what is visible becomes ordinary content. A page that draws on a layer which the file opens switched off is refused: leaving the content out would mean rewriting it.

**Every imported page is a form XObject** over `[0, 0, width, height]`, with `/Rotate`, the CropBox and `/UserUnit` in its matrix. A letterhead and a merged page are then the same thing, a form is stored once however many pages use it, and watermarks are placed in the same way on every page. Streams are copied packed, so text and images keep their bytes. The engine gained `FormXObject` and `Page::placeForm()`.

**Limits** (`Limits`): bytes of all imported files (32 MB), objects per file (100,000), parsed values (500,000), bytes per unpacked stream (32 MB) and in all (256 MB); `maxPages`, `maxImagePixels` and the time limit apply too. Fixed in code: nesting 64, page tree depth 64, 256 cross-reference sections, 4 filters on a stream, 65,536 keys in a dictionary, 65,536 names in content, 1 MB per string, 16 objects needed to read another.

**API** (on `Document`): `letterhead()`, `watermark()`, `watermarkImage()`, `prepend()` and `append()`; `PdfSource` names a file or bytes. Paths are the calling program's choice and are not restricted to `baseDir`; HTML cannot name an imported file. `prepend()` and `append()` also take a `Document`, so that pages can go between rendered documents. Each rendered document keeps its own page numbers, anchors, letterhead and fonts.

A letterhead goes beneath the rendered pages of its document, not beneath imported ones. A watermark of the document that `render()` is called on covers the whole file; its page numbers count in the finished file.

## Alternatives

| Option | Why not |
|---|---|
| Copy php-pdf's reader and merger as they are | No limits, copies active content, loses hybrid files |
| Copy imported pages as pages, keeping `/Rotate` | Watermarks and links would need a second path for rotated and cropped pages |
| Repair broken files by scanning for objects | More code exposed to hostile input, and a guess at what the file means |
| Encrypted files with an empty password | Needs the decryption code; can follow if asked for |

## Consequences

- Dropped, with a warning: form fields (filled-in values disappear with them), annotations other than links, scripts, attached files, bookmarks, accessibility tags, the layers themselves. A merged file is therefore not tagged, and a signature does not survive.
- Merged pages have no `/Rotate` or CropBox of their own. They look and measure the same, but content outside the crop stays in the file, unseen.
- A page with content on a hidden layer (a draft stamp, say) has to be flattened before it can be imported.
- What is inside image and font data, such as camera data in a JPEG, is copied with it.
- Fonts are not shared between imported files or between rendered documents, so merged files can be larger than they need to be.
- Imported bytes are held more than once while the file is written. One file of 24 MB fits within 128 MB (measured peak 99 MB); 30 MB ends in an exception.
- Output is checked with qpdf, not with a PDF/A validator. PDF/A output, when it comes, has to refuse or check imported pages.
- To reconsider: repair, if real files are often refused; decryption; keeping bookmarks.
