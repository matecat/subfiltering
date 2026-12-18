<?php

namespace Matecat\SubFiltering\Tests;

use Matecat\SubFiltering\Utils\DataRefReplacer;
use Matecat\XmlParser\XmlParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionException;
use ReflectionMethod;

/**
 * DataRefReplacer::xmlParserView() copies the steps of the protected AbstractParser::removeNotPrintableChars() of
 * matecat/xml-dom-parser (composer.json allows any 2.x, and there is no composer.lock). If a release changes those
 * steps, replace() and restore() would read other markup than XmlParser: this test fails first.
 */
class XmlParserViewTest extends TestCase
{
    /**
     * @return array<string,array{0:string}>
     */
    public static function stringProvider(): array
    {
        return [
            'plain text' => ['a <ph id="1" dataRef="d1"/> é'],
            'a raw C0 character' => ["a\x01b"],
            'a raw DEL' => ["a\x7Fb"],
            'a raw TAB, LF and CR' => ["a\tb\nc\rd"],
            'raw C0 characters in a closing pc' => ["</pc\x01>, </p\x01c>, </pc\x0B>"],
            'a reference with one digit' => ['a&#x1;b'],
            'a reference with a leading zero' => ['a&#x01;b'],
            'a reference with two leading zeros' => ['a&#x001;b'],
            'a reference with one letter' => ['a&#xF;b &#x0F;'],
            'an upper case reference' => ['a&#x1F;b'],
            'a lower case reference' => ['a&#x1f;b'],
            'a lower case reference in a closing pc' => ['<pc id="1" dataRefStart="d1">t</pc&#x1f;>'],
            'a reference to DEL' => ['a&#x7F;b &#x07F;'],
            'a decimal reference to DEL' => ['a&#127;b'],
            'decimal references to C0 characters' => ['a&#1;b&#01;c&#31;'],
            'references to a TAB, a LF and a CR' => ['a&#x9;b&#x0A;c&#xD;d&#9;'],
            'a reference made by removing a raw TAB' => ["</pc&#x\t1;>"],
            'a reference made by removing a reference' => ['&#x&#x1;1;'],
            'a reference made by removing a reference, found again later' => ['&#x1;&#x&#x2;1;&#x2;'],
            'the same reference many times' => [str_repeat('x&#x09;', 50)],
            'a reference that is not a control character' => ['a&#x20;b&#x1FF;c&#xE9;'],
            'a reference with no semicolon' => ['a&#x1b'],
        ];
    }

    /**
     * @throws ReflectionException
     */
    #[Test]
    #[DataProvider('stringProvider')]
    public function xml_parser_view_is_the_string_xml_parser_reads(string $string): void
    {
        $xmlParser = (new ReflectionClass(XmlParser::class))->newInstanceWithoutConstructor();
        $vendor = (new ReflectionMethod($xmlParser, 'removeNotPrintableChars'))->invoke($xmlParser, $string);

        $this->assertSame($vendor, (new ReflectionMethod(DataRefReplacer::class, 'xmlParserView'))->invoke(null, $string));
    }
}
