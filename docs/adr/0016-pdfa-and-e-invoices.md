# 0016 PDF/A, attachments and e-invoices

- Status: Proposed
- Date: 2026-12-29
- Review: not yet

## Context

Invoices and records need archival PDF, and Germany and France use hybrid e-invoices: PDF/A-3 with the invoice as XML. Our copy of php-pdf had PDF/A and attachment code. Checked against the standard, it wrote version 1.4 for every part, no associated-file relationship, attachment names that broke outside ASCII, and it required a third-party ICC profile.

## Decision

- **API:** `Document::pdfA(PdfA)`, `attach(Attachment)`, `facturX($xml, FacturXProfile)`. PDF/A-2 and 3, levels B and U. All text already gets ToUnicode entries, so level U costs nothing.
- **Never a false claim:** what PDF/A cannot hold throws, or is left out with a warning. A missing glyph throws: a substitute would silently change what the document says.
- **Output intent:** `tools/generate-srgb-icc.php` writes a 2.5 KB ICC v2 sRGB profile from the numbers of IEC 61966-2-1, so there is no third-party licence. Samples are therefore RGB or grey only; CMYK images are left out.
- **PDF/A-2 takes no attachments:** it allows only PDF/A files as attachments, which we cannot verify.
- **Invoice XML** comes from the caller. We check well-formedness, root element and guideline identifier. UTF-8 only and no DOCTYPE, so no entities or external loads. Elements, attributes and namespace declarations are counted before parsing, because libxml's memory is outside `memory_limit`.
- **Names and values** follow Factur-X 1.10 / ZUGFeRD 2.6 (8 December 2026; [FNFE-MPE](https://fnfe-mpe.org/factur-x/factur-x_en/)). The embedding rules (XMP schema, file names, relationships) were read in the 1.07.2 specification, the newest text freely downloadable; the guideline identifiers agree with Mustang 2.27.0's ZUGFeRD 2.6 rules. `fx:Version` is `1.0`, except for XRechnung, where chapter 7.7 asks for the XRechnung version (`3p0`); rule BR-HYBRID-10 of the same document says `1.0` should be used, which is a warning only.
- **XRechnung** is attached as `xrechnung.xml`, not `factur-x.xml`, as chapter 7.7 requires.

## Alternatives

| Option | Why not |
|---|---|
| Ship the ICC.org or a system sRGB profile | Licence terms to carry, or not present on the server |
| Make the CII XML from the HTML | The HTML lacks the data, and a wrong invoice is worse than none |
| Validate the XML against XSD and Schematron | Large schemas with their own licences; Schematron needs XSLT 2, which PHP lacks |
| Convert CMYK images to RGB | Needs a colour conversion we do not have |

## Consequences

- Conformance is tested with veraPDF in CI, not checked at run time. A user font can still break it.
- New releases of the specification (one aligned with EN 16931-1:2026 is announced for 2027) need the profile table rechecked.
- Level A needs tagged PDF, which the layout does not produce.
