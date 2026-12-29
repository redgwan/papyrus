<?php

declare(strict_types=1);

namespace Papyrus\EInvoice;

use Papyrus\AfRelationship;

/** The profiles of Factur-X and ZUGFeRD (the same format), as of Factur-X 1.10 / ZUGFeRD 2.6. */
enum FacturXProfile: string
{
    case Minimum = 'MINIMUM';
    case BasicWl = 'BASIC WL';
    case Basic = 'BASIC';
    case En16931 = 'EN 16931';
    case Extended = 'EXTENDED';
    /** The German XRechnung in a Factur-X file */
    case XRechnung = 'XRECHNUNG';

    /** The name that the invoice XML must be attached under */
    public function fileName(): string
    {
        return $this === self::XRechnung ? 'xrechnung.xml' : 'factur-x.xml';
    }

    /** Whether the XML names this profile in its guideline identifier (BT-24) */
    public function matches(string $guideline): bool
    {
        return match ($this) {
            self::Minimum => $guideline === 'urn:factur-x.eu:1p0:minimum',
            self::BasicWl => $guideline === 'urn:factur-x.eu:1p0:basicwl',
            self::Basic => $guideline === 'urn:cen.eu:en16931:2017#compliant#urn:factur-x.eu:1p0:basic',
            self::En16931 => $guideline === 'urn:cen.eu:en16931:2017',
            self::Extended => $guideline === 'urn:cen.eu:en16931:2017#conformant#urn:factur-x.eu:1p0:extended',
            self::XRechnung => preg_match('~^urn:cen\.eu:en16931:2017#compliant#urn:xeinkauf\.de:kosit:xrechnung_\d+\.\d+$~D', $guideline) === 1,
        };
    }

    /**
     * MINIMUM and BASIC WL lack parts of the invoice that the pages show, so their XML is data
     * of the document; the others say the same as the pages.
     */
    public function relationship(): AfRelationship
    {
        return $this === self::Minimum || $this === self::BasicWl ? AfRelationship::Data : AfRelationship::Alternative;
    }

    /** @return list<AfRelationship> Those that the specification allows somewhere */
    public function relationships(): array
    {
        return match ($this) {
            self::Minimum, self::BasicWl => [AfRelationship::Data],
            self::XRechnung => [AfRelationship::Alternative],
            // France also allows Source and Data; Germany requires Alternative.
            default => [AfRelationship::Alternative, AfRelationship::Source, AfRelationship::Data],
        };
    }
}
