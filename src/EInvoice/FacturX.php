<?php

declare(strict_types=1);

namespace Papyrus\EInvoice;

use Papyrus\AfRelationship;
use Papyrus\Attachment;
use Papyrus\Budget;
use Papyrus\Limits;
use Papyrus\PapyrusException;

/**
 * The invoice XML of a Factur-X / ZUGFeRD file, given by the caller: Papyrus does not make it
 * from the HTML. It is checked for what the PDF states about it (well-formed, CII invoice, the
 * stated profile), not against the schema or the business rules of the invoice.
 */
final readonly class FacturX
{
    private const string CII = 'urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100';

    private const string RAM = 'urn:un:unece:uncefact:data:standard:ReusableAggregateBusinessInformationEntity:100';

    /** The namespace of the XMP properties, the same since Factur-X 1.0 */
    private const string NS = 'urn:factur-x:pdfa:CrossIndustryDocument:invoice:1p0#';

    /*
     * libxml's memory is not counted by memory_limit, so markup is counted before parsing.
     * Every element takes one "<" or two, every attribute one "=".
     */
    private const int MAX_TAGS = 200_000;

    private const int MAX_EQUALS = 100_000;

    /** Looking up namespaces takes longer with every declaration. */
    private const int MAX_NAMESPACES = 1000;

    public function __construct(
        private string $xml,
        private FacturXProfile $profile,
        private ?AfRelationship $relationship = null,
    ) {
        if ($relationship !== null && ! in_array($relationship, $profile->relationships(), true)) {
            throw new PapyrusException("The profile {$profile->value} does not allow the relationship {$relationship->value}.");
        }
    }

    /**
     * Checks the XML and returns it as the file to attach.
     *
     * @throws PapyrusException when it is not a CII invoice of the stated profile
     */
    public function attachment(Limits $limits): Attachment
    {
        $this->check($limits);

        return new Attachment(
            $this->profile->fileName(),
            $this->xml,
            'text/xml',
            'Factur-X/ZUGFeRD invoice',
            $this->relationship ?? $this->profile->relationship(),
        );
    }

    /** The XMP properties with the schema that PDF/A requires for them; call after attachment() */
    public function xmp(): string
    {
        $namespace = self::NS;
        // The specification asks for 1.0, but for XRechnung for the version of XRechnung.
        $version = '1.0';
        if ($this->profile === FacturXProfile::XRechnung && preg_match('~xrechnung_(\d+)\.(\d+)~', $this->guideline($this->parse()), $m) === 1) {
            $version = "{$m[1]}p{$m[2]}";
        }
        $properties = '';
        foreach ([
            'DocumentType' => 'The type of the embedded document: INVOICE',
            'DocumentFileName' => 'The name of the embedded XML invoice file',
            'Version' => 'The version of the Factur-X XML schema',
            'ConformanceLevel' => 'The profile of the embedded Factur-X data',
        ] as $name => $description) {
            $properties .= <<<XMP

                <rdf:li rdf:parseType="Resource">
                  <pdfaProperty:name>$name</pdfaProperty:name>
                  <pdfaProperty:valueType>Text</pdfaProperty:valueType>
                  <pdfaProperty:category>external</pdfaProperty:category>
                  <pdfaProperty:description>$description</pdfaProperty:description>
                </rdf:li>
XMP;
        }

        return <<<XMP

    <rdf:Description rdf:about="" xmlns:fx="$namespace">
      <fx:DocumentType>INVOICE</fx:DocumentType>
      <fx:DocumentFileName>{$this->profile->fileName()}</fx:DocumentFileName>
      <fx:Version>$version</fx:Version>
      <fx:ConformanceLevel>{$this->profile->value}</fx:ConformanceLevel>
    </rdf:Description>
    <rdf:Description rdf:about=""
        xmlns:pdfaExtension="http://www.aiim.org/pdfa/ns/extension/"
        xmlns:pdfaSchema="http://www.aiim.org/pdfa/ns/schema#"
        xmlns:pdfaProperty="http://www.aiim.org/pdfa/ns/property#">
      <pdfaExtension:schemas>
        <rdf:Bag>
          <rdf:li rdf:parseType="Resource">
            <pdfaSchema:schema>Factur-X PDFA Extension Schema</pdfaSchema:schema>
            <pdfaSchema:namespaceURI>$namespace</pdfaSchema:namespaceURI>
            <pdfaSchema:prefix>fx</pdfaSchema:prefix>
            <pdfaSchema:property>
              <rdf:Seq>$properties
              </rdf:Seq>
            </pdfaSchema:property>
          </rdf:li>
        </rdf:Bag>
      </pdfaExtension:schemas>
    </rdf:Description>
XMP;
    }

    private function check(Limits $limits): void
    {
        $document = $this->parse($limits);
        $root = $document->documentElement;
        if ($root === null || $root->localName !== 'CrossIndustryInvoice' || $root->namespaceURI !== self::CII) {
            throw new PapyrusException('The invoice XML is not a UN/CEFACT Cross Industry Invoice: its root must be CrossIndustryInvoice in '.self::CII.'.');
        }
        $guideline = $this->guideline($document);
        if (! $this->profile->matches($guideline)) {
            throw new PapyrusException("The invoice XML does not have the profile {$this->profile->value}: its guideline identifier is \"".mb_strcut(mb_scrub($guideline, 'UTF-8'), 0, 200).'".');
        }
    }

    private function guideline(\DOMDocument $document): string
    {
        $xpath = new \DOMXPath($document);
        $xpath->registerNamespace('rsm', self::CII);
        $xpath->registerNamespace('ram', self::RAM);
        $nodes = $xpath->query('/rsm:CrossIndustryInvoice/rsm:ExchangedDocumentContext/ram:GuidelineSpecifiedDocumentContextParameter/ram:ID');
        $node = $nodes === false || $nodes->length !== 1 ? null : $nodes->item(0);
        if (! $node instanceof \DOMNode) {
            throw new PapyrusException('The invoice XML needs exactly one guideline identifier (GuidelineSpecifiedDocumentContextParameter/ID).');
        }

        return trim($node->textContent);
    }

    /** Without entities, a DTD or the network. */
    private function parse(?Limits $limits = null): \DOMDocument
    {
        $xml = $this->xml;
        if ($limits !== null) {
            if (strlen($xml) > $limits->maxInvoiceXmlBytes) {
                throw new PapyrusException('The invoice XML is larger than '.$limits->maxInvoiceXmlBytes.' bytes (Limits::$maxInvoiceXmlBytes).');
            }
            // UTF-8 only, so that the checks on the bytes below see what the parser sees.
            $declared = preg_match('~^(?:\xEF\xBB\xBF)?<\?xml\s[^>]*?\sencoding\s*=\s*["\']([^"\']*)~', $xml, $m) === 1 ? $m[1] : 'utf-8';
            if (strcasecmp($declared, 'utf-8') !== 0 || str_contains($xml, "\0") || ! mb_check_encoding($xml, 'UTF-8')) {
                throw new PapyrusException('The invoice XML must be in UTF-8.');
            }
            if (str_contains($xml, '<!DOCTYPE') || str_contains($xml, '<!ENTITY')) {
                throw new PapyrusException('The invoice XML may not have a document type declaration.');
            }
            if (substr_count($xml, '<') > self::MAX_TAGS || substr_count($xml, '=') > self::MAX_EQUALS
                || substr_count($xml, 'xmlns') > self::MAX_NAMESPACES) {
                throw new PapyrusException('The invoice XML has too many elements, attributes or namespaces.');
            }
            Budget::need(2 * strlen($xml));
        }
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            libxml_clear_errors();
            // No LIBXML_NOENT, LIBXML_DTDLOAD or LIBXML_PARSEHUGE: entities and depth stay limited.
            $loaded = $xml !== '' && $document->loadXML($xml, LIBXML_NONET);
            $error = libxml_get_last_error();
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        if (! $loaded || ($error !== false && $error->level > LIBXML_ERR_WARNING) || $document->doctype !== null) {
            throw new PapyrusException('The invoice XML is not well-formed'.($error === false ? '.' : ': line '.$error->line.', '.mb_scrub(trim($error->message), 'UTF-8')));
        }

        return $document;
    }
}
