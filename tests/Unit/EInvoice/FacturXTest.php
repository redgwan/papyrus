<?php

declare(strict_types=1);

namespace Papyrus\Tests\Unit\EInvoice;

use Papyrus\AfRelationship;
use Papyrus\EInvoice\FacturX;
use Papyrus\EInvoice\FacturXProfile;
use Papyrus\Limits;
use Papyrus\PapyrusException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(FacturX::class)]
#[CoversClass(FacturXProfile::class)]
final class FacturXTest extends TestCase
{
    private const string NAMESPACES = 'xmlns:rsm="urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100" xmlns:ram="urn:un:unece:uncefact:data:standard:ReusableAggregateBusinessInformationEntity:100"';

    private static function xml(string $guideline = 'urn:cen.eu:en16931:2017', string $body = '', string $head = ''): string
    {
        return $head.'<rsm:CrossIndustryInvoice '.self::NAMESPACES.'><rsm:ExchangedDocumentContext><ram:GuidelineSpecifiedDocumentContextParameter>'
            ."<ram:ID>$guideline</ram:ID></ram:GuidelineSpecifiedDocumentContextParameter></rsm:ExchangedDocumentContext>$body</rsm:CrossIndustryInvoice>";
    }

    /** @return iterable<string, array{FacturXProfile, string, AfRelationship}> */
    public static function profiles(): iterable
    {
        yield 'minimum' => [FacturXProfile::Minimum, 'urn:factur-x.eu:1p0:minimum', AfRelationship::Data];
        yield 'basic wl' => [FacturXProfile::BasicWl, 'urn:factur-x.eu:1p0:basicwl', AfRelationship::Data];
        yield 'basic' => [FacturXProfile::Basic, 'urn:cen.eu:en16931:2017#compliant#urn:factur-x.eu:1p0:basic', AfRelationship::Alternative];
        yield 'en 16931' => [FacturXProfile::En16931, 'urn:cen.eu:en16931:2017', AfRelationship::Alternative];
        yield 'extended' => [FacturXProfile::Extended, 'urn:cen.eu:en16931:2017#conformant#urn:factur-x.eu:1p0:extended', AfRelationship::Alternative];
        yield 'xrechnung' => [FacturXProfile::XRechnung, 'urn:cen.eu:en16931:2017#compliant#urn:xeinkauf.de:kosit:xrechnung_3.0', AfRelationship::Alternative];
    }

    #[DataProvider('profiles')]
    public function testProfileIsReadFromTheXml(FacturXProfile $profile, string $guideline, AfRelationship $relationship): void
    {
        $file = (new FacturX(self::xml($guideline), $profile))->attachment(new Limits());

        self::assertSame($relationship, $file->relationship);
        self::assertSame('text/xml', $file->mimeType);
        foreach (FacturXProfile::cases() as $other) {
            self::assertSame($other === $profile, $other->matches($guideline), $other->value);
        }
    }

    /** @return iterable<string, array{string, string}> */
    public static function refused(): iterable
    {
        yield 'another profile' => [self::xml('urn:factur-x.eu:1p0:minimum'), 'does not have the profile'];
        yield 'no guideline' => ['<rsm:CrossIndustryInvoice '.self::NAMESPACES.'/>', 'exactly one guideline'];
        yield 'another root' => ['<Invoice/>', 'not a UN/CEFACT'];
        yield 'not well-formed' => ['<a><b></a>', 'not well-formed'];
        yield 'empty' => ['', 'not well-formed'];
        yield 'external entity' => [self::xml(body: '<a>&x;</a>', head: '<!DOCTYPE r [<!ENTITY x SYSTEM "file:///etc/passwd">]>'), 'document type declaration'];
        yield 'entity bomb' => ['<!DOCTYPE l [<!ENTITY a "aaaa"><!ENTITY b "&a;&a;&a;&a;">]><l>&b;</l>', 'document type declaration'];
        yield 'undefined entity' => [self::xml(body: '<a>&nope;</a>'), 'not well-formed'];
        yield 'UTF-16' => [mb_convert_encoding(self::xml(), 'UTF-16', 'UTF-8'), 'UTF-8'];
        yield 'another encoding' => ['<?xml version="1.0" encoding="UTF-7"?>'.self::xml(), 'UTF-8'];
        yield 'too deep' => [self::xml(body: str_repeat('<a>', 1000).str_repeat('</a>', 1000)), 'not well-formed'];
        yield 'too many elements' => [self::xml(body: str_repeat('<a/>', 200_001)), 'too many'];
        yield 'too many namespaces' => [self::xml(body: str_repeat('<a xmlns="u"/>', 1001)), 'too many'];
    }

    #[DataProvider('refused')]
    public function testHostileOrWrongXmlIsRefused(string $xml, string $message): void
    {
        $this->expectException(PapyrusException::class);
        $this->expectExceptionMessage($message);
        (new FacturX($xml, FacturXProfile::En16931))->attachment(new Limits());
    }

    public function testSizeIsLimited(): void
    {
        $this->expectExceptionMessage('maxInvoiceXmlBytes');
        (new FacturX(self::xml(), FacturXProfile::En16931))->attachment(new Limits(maxInvoiceXmlBytes: 100));
    }

    public function testRelationshipMustSuitTheProfile(): void
    {
        $source = new FacturX(self::xml(), FacturXProfile::En16931, AfRelationship::Source);
        self::assertSame(AfRelationship::Source, $source->attachment(new Limits())->relationship);

        $this->expectException(PapyrusException::class);
        new FacturX(self::xml(), FacturXProfile::Minimum, AfRelationship::Alternative);
    }
}
