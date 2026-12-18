<?php

namespace Matecat\SubFiltering\Tests;

use Matecat\SubFiltering\Enum\CTypeEnum;
use Matecat\SubFiltering\Filters\RemoveDangerousChars;
use Matecat\SubFiltering\Utils\DataRefReplacer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use RuntimeException;

class DataReplacerTest extends TestCase
{
    #[Test]
    public function can_replace_pc_with_adjacent_angle_brackets(): void
    {
        $map = [
            'source1' => 'a',
            'source2' => 'b',
            'source3' => 'c',
        ];

        $dataReplacer = new DataRefReplacer($map);

        $string = '<pc id="source1" dataRefStart="source1">Age (if exact date is not available</pc><pc id="source2" dataRefStart="source2"> &lt;day,month,year>&amp;nbsp; </pc><pc id="source3" dataRefStart="source3">or we have work/education history to prove the age difference)</pc>';
        $expected = '<ph id="source1_1" ctype="'
            . CTypeEnum::PC_OPEN_DATA_REF->value . '" equiv-text="base64:YQ==" x-orig="PHBjIGlkPSJzb3VyY2UxIiBkYXRhUmVmU3RhcnQ9InNvdXJjZTEiPg=="/>Age (if exact date is not available<ph id="source1_2" ctype="'
            . CTypeEnum::PC_CLOSE_DATA_REF->value . '" equiv-text="base64:YQ==" x-orig="PC9wYz4="/><ph id="source2_1" ctype="'
            . CTypeEnum::PC_OPEN_DATA_REF->value . '" equiv-text="base64:Yg==" x-orig="PHBjIGlkPSJzb3VyY2UyIiBkYXRhUmVmU3RhcnQ9InNvdXJjZTIiPg=="/> &lt;day,month,year>&amp;nbsp; <ph id="source2_2" ctype="'
            . CTypeEnum::PC_CLOSE_DATA_REF->value . '" equiv-text="base64:Yg==" x-orig="PC9wYz4="/><ph id="source3_1" ctype="'
            . CTypeEnum::PC_OPEN_DATA_REF->value . '" equiv-text="base64:Yw==" x-orig="PHBjIGlkPSJzb3VyY2UzIiBkYXRhUmVmU3RhcnQ9InNvdXJjZTMiPg=="/>or we have work/education history to prove the age difference)<ph id="source3_2" ctype="'
            . CTypeEnum::PC_CLOSE_DATA_REF->value . '" equiv-text="base64:Yw==" x-orig="PC9wYz4="/>';

        $this->assertEquals($expected, $dataReplacer->replace($string));
        $this->assertEquals($string, $dataReplacer->restore($expected));
    }

    #[Test]
    public function can_replace_ph_with_null_values_in_original_map(): void
    {
        $map = [
            'd1' => null
        ];

        $dataReplacer = new DataRefReplacer($map);

        $string = '<ph dataRef="d1" id="d1"/> ciao';
        $expected = '<ph id="d1" ctype="' . CTypeEnum::PH_DATA_REF->value . '" equiv-text="base64:TlVMTA==" x-orig="PHBoIGRhdGFSZWY9ImQxIiBpZD0iZDEiLz4="/> ciao';

        $this->assertEquals($expected, $dataReplacer->replace($string));
        $this->assertEquals($string, $dataReplacer->restore($expected));
    }

    #[Test]
    public function can_replace_pc_with_null_values_in_original_map(): void
    {
        $map = [
            'source1' => null
        ];

        $dataReplacer = new DataRefReplacer($map);

        $string = '<pc id="source1" dataRefStart="source1">ciao</pc>';
        $expected = '<ph id="source1_1" ctype="'
            . CTypeEnum::PC_OPEN_DATA_REF->value . '" equiv-text="base64:TlVMTA==" x-orig="PHBjIGlkPSJzb3VyY2UxIiBkYXRhUmVmU3RhcnQ9InNvdXJjZTEiPg=="/>ciao<ph id="source1_2" ctype="'
            . CTypeEnum::PC_CLOSE_DATA_REF->value . '" equiv-text="base64:TlVMTA==" x-orig="PC9wYz4="/>';

        $this->assertEquals($expected, $dataReplacer->replace($string));
        $this->assertEquals($string, $dataReplacer->restore($expected));
    }

    #[Test]
    public function can_add_id_to_ph_ec_sc_when_is_missing(): void
    {
        $map = [
            'd1' => '&lt;x/&gt;',
            'd2' => '&lt;br\/&gt;',
        ];

        $string = '<ph dataRef="d1" id="d1"/><ec dataRef="d2" startRef="5" subType="xlf:b" type="fmt"/>';
        $expected = '<ph id="d1" ctype="'
            . CTypeEnum::PH_DATA_REF->value . '" equiv-text="base64:Jmx0O3gvJmd0Ow==" x-orig="PHBoIGRhdGFSZWY9ImQxIiBpZD0iZDEiLz4="/><ph id="d2" ctype="'
            . CTypeEnum::EC_DATA_REF->value . '" equiv-text="base64:Jmx0O2JyXC8mZ3Q7" x-orig="PGVjIGRhdGFSZWY9ImQyIiBzdGFydFJlZj0iNSIgc3ViVHlwZT0ieGxmOmIiIHR5cGU9ImZtdCIvPg=="/>';

        $dataReplacer = new DataRefReplacer($map);
        $this->assertEquals($expected, $dataReplacer->replace($string));
        $this->assertEquals($string, $dataReplacer->restore($expected));
    }

    #[Test]
    public function can_replace_and_restore_data_with_ph_with_same_ids(): void
    {
        $map = [
            'd1' => '&lt;br\/&gt;',
        ];

        $string = 'San Francisco, CA<ph dataRef="d1" id="1" subType="xlf:lb" type="fmt"/>650 California St, Ste 2950<ph dataRef="d1" id="2" subType="xlf:lb" type="fmt"/>San Francisco<ph dataRef="d1" id="3" subType="xlf:lb" type="fmt"/>CA 94108';
        $expected = 'San Francisco, CA<ph id="1" ctype="'
            . CTypeEnum::PH_DATA_REF->value . '" equiv-text="base64:Jmx0O2JyXC8mZ3Q7" x-orig="PHBoIGRhdGFSZWY9ImQxIiBpZD0iMSIgc3ViVHlwZT0ieGxmOmxiIiB0eXBlPSJmbXQiLz4="/>650 California St, Ste 2950<ph id="2" ctype="'
            . CTypeEnum::PH_DATA_REF->value . '" equiv-text="base64:Jmx0O2JyXC8mZ3Q7" x-orig="PHBoIGRhdGFSZWY9ImQxIiBpZD0iMiIgc3ViVHlwZT0ieGxmOmxiIiB0eXBlPSJmbXQiLz4="/>San Francisco<ph id="3" ctype="'
            . CTypeEnum::PH_DATA_REF->value . '" equiv-text="base64:Jmx0O2JyXC8mZ3Q7" x-orig="PHBoIGRhdGFSZWY9ImQxIiBpZD0iMyIgc3ViVHlwZT0ieGxmOmxiIiB0eXBlPSJmbXQiLz4="/>CA 94108';

        $dataReplacer = new DataRefReplacer($map);
        $this->assertEquals($expected, $dataReplacer->replace($string));
        $this->assertEquals($string, $dataReplacer->restore($expected));
    }

    #[Test]
    public function do_nothing_with_ph_tags_without_dataref(): void
    {
        $map = [
            'source3' => '&lt;/a&gt;',
            'source4' => '&lt;br&gt;',
            'source5' => '&lt;br&gt;',
            'source1' => '&lt;br&gt;',
            'source2' => '&lt;a href=%s&gt;',
        ];

        $string = 'Hi <ph id="mtc_1" equiv-text="base64:JXM="/> .';
        $expected = 'Hi <ph id="mtc_1" equiv-text="base64:JXM="/> .';

        $dataReplacer = new DataRefReplacer($map);

        $this->assertEquals($expected, $dataReplacer->replace($string));
    }

    #[Test]
    public function do_nothing_with_empty_map(): void
    {
        $map = [];

        $string = '<ph id="mtc_1" dataRef="x5" equiv-text="base64:Jmx0O2gyJmd0Ow=="/>Aanvullende richtlijnen voor hosts van privékamers en gedeelde ruimtes<ph id="mtc_2" equiv-text="base64:Jmx0Oy9oMiZndDs="/> stellen.';
        $expected = '<ph id="mtc_1" dataRef="x5" equiv-text="base64:Jmx0O2gyJmd0Ow=="/>Aanvullende richtlijnen voor hosts van privékamers en gedeelde ruimtes<ph id="mtc_2" equiv-text="base64:Jmx0Oy9oMiZndDs="/> stellen.';

        $dataReplacer = new DataRefReplacer($map);

        $this->assertEquals($expected, $dataReplacer->replace($string));
    }

    #[Test]
    public function can_replace_data(): void
    {
        $map = [
            'source1' => '${AMOUNT}',
            'source2' => '${RIDER}',
        ];

        $dataReplacer = new DataRefReplacer($map);

        $string = 'Hai raccolto >ph id="source1" dataRef="source1" equiv-text="base64:JHtBTU9VTlR9"/>&amp;nbsp; da >ph id="source2" dataRef="source2" equiv-text="base64:JHtSSURFUn0="/>?';
        $expected = 'Hai raccolto >ph id="source1" dataRef="source1" equiv-text="base64:JHtBTU9VTlR9"/>&amp;nbsp; da >ph id="source2" dataRef="source2" equiv-text="base64:JHtSSURFUn0="/>?';

        $this->assertEquals($expected, $dataReplacer->replace($string));

        $string = 'Ai colectat <ph id="source1" dataRef="source1"/> din <ph id="source2" dataRef="source2"/>?';
        $expected = 'Ai colectat <ph id="source1" ctype="'
            . CTypeEnum::PH_DATA_REF->value . '" equiv-text="base64:JHtBTU9VTlR9" x-orig="PHBoIGlkPSJzb3VyY2UxIiBkYXRhUmVmPSJzb3VyY2UxIi8+"/> din <ph id="source2" ctype="'
            . CTypeEnum::PH_DATA_REF->value . '" equiv-text="base64:JHtSSURFUn0=" x-orig="PHBoIGlkPSJzb3VyY2UyIiBkYXRhUmVmPSJzb3VyY2UyIi8+"/>?';

        $this->assertEquals($expected, $dataReplacer->replace($string));
    }

    #[Test]
    public function can_replace_and_restore_data(): void
    {
        $map = [
            'source1' => '${AMOUNT}',
            'source2' => '${RIDER}',
        ];

        $string = 'Hai raccolto <ph id="source1" dataRef="source1"/>  da <ph id="source2" dataRef="source2"/>?';
        $expected = 'Hai raccolto <ph id="source1" ctype="'
            . CTypeEnum::PH_DATA_REF->value . '" equiv-text="base64:JHtBTU9VTlR9" x-orig="PHBoIGlkPSJzb3VyY2UxIiBkYXRhUmVmPSJzb3VyY2UxIi8+"/>  da <ph id="source2" ctype="'
            . CTypeEnum::PH_DATA_REF->value . '" equiv-text="base64:JHtSSURFUn0=" x-orig="PHBoIGlkPSJzb3VyY2UyIiBkYXRhUmVmPSJzb3VyY2UyIi8+"/>?';

        $dataReplacer = new DataRefReplacer($map);

        $this->assertEquals($expected, $dataReplacer->replace($string));
        $this->assertEquals($string, $dataReplacer->restore($expected));
    }

    #[Test]
    public function idempotent_on_empty_map(): void
    {
        $map = [];

        $string = 'Hai raccolto <ph id="source1" dataRef="source1"/>  da <ph id="source2" dataRef="source2"/>?';
        $expected = 'Hai raccolto <ph id="source1" dataRef="source1"/>  da <ph id="source2" dataRef="source2"/>?';

        $dataReplacer = new DataRefReplacer($map);

        $this->assertEquals($expected, $dataReplacer->replace($string));
        $this->assertEquals($string, $dataReplacer->restore($expected));
    }

    #[Test]
    public function can_replace_and_restore_data_test_2(): void
    {
        // sample test
        $map = [
            'source1' => '${recipientName}'
        ];

        $string = '<ph id="source1" dataRef="source1"/> changed the address';
        $expected = '<ph id="source1" ctype="' . CTypeEnum::PH_DATA_REF->value . '" equiv-text="base64:JHtyZWNpcGllbnROYW1lfQ==" x-orig="PHBoIGlkPSJzb3VyY2UxIiBkYXRhUmVmPSJzb3VyY2UxIi8+"/> changed the address';
        $dataReplacer = new DataRefReplacer($map);

        $this->assertEquals($expected, $dataReplacer->replace($string));
        $this->assertEquals($string, $dataReplacer->restore($expected));

        // EC tag
        $string = '<ec id="source1" dataRef="source1"/> changed the address';
        $expected = '<ph id="source1" ctype="' . CTypeEnum::EC_DATA_REF->value . '" equiv-text="base64:JHtyZWNpcGllbnROYW1lfQ==" x-orig="PGVjIGlkPSJzb3VyY2UxIiBkYXRhUmVmPSJzb3VyY2UxIi8+"/> changed the address';
        $dataReplacer = new DataRefReplacer($map);

        $this->assertEquals($expected, $dataReplacer->replace($string));
        $this->assertEquals($string, $dataReplacer->restore($expected));
    }

    #[Test]
    public function can_replace_and_restore_data_test_3(): void
    {
        // more complex test
        $map = [
            'source1' => '${recipientName}',
            'source2' => 'Babbo Natale',
            'source3' => 'La Befana',
        ];

        $string = '<ph id="source1" dataRef="source1"/> lorem <ec id="source2" dataRef="source2"/> ipsum <sc id="source3" dataRef="source3"/> changed';
        $expected = '<ph id="source1" ctype="'
            . CTypeEnum::PH_DATA_REF->value . '" equiv-text="base64:JHtyZWNpcGllbnROYW1lfQ==" x-orig="PHBoIGlkPSJzb3VyY2UxIiBkYXRhUmVmPSJzb3VyY2UxIi8+"/> lorem <ph id="source2" ctype="'
            . CTypeEnum::EC_DATA_REF->value . '" equiv-text="base64:QmFiYm8gTmF0YWxl" x-orig="PGVjIGlkPSJzb3VyY2UyIiBkYXRhUmVmPSJzb3VyY2UyIi8+"/> ipsum <ph id="source3" ctype="'
            . CTypeEnum::SC_DATA_REF->value . '" equiv-text="base64:TGEgQmVmYW5h" x-orig="PHNjIGlkPSJzb3VyY2UzIiBkYXRhUmVmPSJzb3VyY2UzIi8+"/> changed';

        $dataReplacer = new DataRefReplacer($map);

        $this->assertEquals($expected, $dataReplacer->replace($string));
        $this->assertEquals($string, $dataReplacer->restore($expected));
    }

    #[Test]
    public function can_replace_and_restore_data_test_4(): void
    {
        // sample test
        $map = [
            "source3" => '&amp;lt;br&amp;gt;',
            "source34" => '&amp;lt;div&amp;gt;',
            "source45" > '&amp;lt;a href=&amp;s.uber.co =m /&amp;quot;&amp;gt;',
            "source30" => '&amp;lt;div&amp;gt;',
            "source41" => '&amp;lt;div&amp;gt;',
            "source52" => '&amp;lt;/div&amp;gt;',
            "source17" => '&amp;lt;div&amp;gt;',
            "source28" => '&amp;lt;div&amp;gt;',
            "source8" => '&amp;lt;br&amp;gt;',
            "source39" => '&amp;lt;/b&amp;gt;',
            "source13" => '&amp;lt;br&amp;gt;',
            "source24" => '&amp;lt;div&amp;gt;',
            "source4" => '&amp;lt;/div&amp;gt;',
            "source35" => '&amp;lt;br&amp;gt;',
            "source46" => '&amp;lt;/a&amp;gt;',
            "source20" => '&amp;lt;div&amp;gt;',
            "source31" => '&amp;lt;a href=&amp;s.uber.co =m /&amp;quot;&amp;gt;',
            "source42" => '&amp;lt;br&amp;gt;',
            "source53" => '&amp;lt;div&amp;gt;',
            "source18" => '&amp;lt;br&amp;gt;',
            "source29" => '&amp;lt;/div&amp;gt;',
            "source9" => '&amp;lt;/div&amp;gt;',
            "source14" => '&amp;lt;/div&amp;gt;',
            "source25" => '&amp;lt;b&amp;gt;',
            "source5" => '&amp;lt;div&amp;gt;',
            "source36" => '&amp;lt;/div&amp;gt;',
            "source47" => '&amp;lt;b&amp;gt;',
            "source10" => '&amp;lt;div&amp;gt;',
            "source21" => '&amp;lt;a href=&amp;quot;https://www.uber.com/s/voucher =s /&amp;quot;&amp;gt;',
            "source1" => '{Rider First Name}',
            "source32" => '&amp;lt;/a&amp;gt;',
            "source43" => '&amp;lt;/div&amp;gt;',
            "source54" => '&amp;lt;/div&amp;gt;',
            "source50" => '&amp;lt;div&amp;gt;',
            "source19" => '&amp;lt;/div&amp;gt;',
            "source15" => '&amp;lt;div&amp;gt;',
            "source26" => '&amp;lt;/b&amp;gt;',
            "source6" => '&amp;lt;/div&amp;gt;',
            "source37" => '&amp;lt;div&amp;gt;',
            "source48" => '&amp;lt;/b&amp;gt;',
            "source11" => '&amp;lt;/div&amp;gt;',
            "source22" => '&amp;lt;/a&amp;gt;',
            "source2" => '&amp;lt;div&amp;gt;',
            "source33" => '&amp;lt;/div&amp;gt;',
            "source44" => '&amp;lt;div&amp;gt;',
            "source40" => '&amp;lt;/div&amp;gt;',
            "source51" => '&amp;lt;br&amp;gt;',
            "source16" => '&amp;lt;/div&amp;gt;',
            "source27" => '&amp;lt;/div&amp;gt;',
            "source7" => '&amp;lt;div&amp;gt;',
            "source38" => '&amp;lt;b&amp;gt;',
            "source49" => '&amp;lt;/div&amp;gt;',
            "source12" => '&amp;lt;div&amp;gt;',
            "source23" => '&amp;lt;/div&amp;gt;'
        ];

        $string = 'Hi <ph id="source1" dataRef="source1"/>,<ph id="source2" dataRef="source2"/><ph id="source3" dataRef="source3"/><ph id="source4" dataRef="source4"/><ph id="source5" dataRef="source5"/>Thanks for reaching out.<ph id="source6" dataRef="source6"/><ph id="source7" dataRef="source7"/><ph id="source8" dataRef="source8"/><ph id="source9" dataRef="source9"/><ph id="source10" dataRef="source10"/>Vouchers can be used to treat customers or employees by covering the cost of rides and meals.<ph id="source11" dataRef="source11"/><ph id="source12" dataRef="source12"/><ph id="source13" dataRef="source13"/><ph id="source14" dataRef="source14"/><ph id="source15" dataRef="source15"/>To start creating vouchers:<ph id="source16" dataRef="source16"/><ph id="source17" dataRef="source17"/><ph id="source18" dataRef="source18"/><ph id="source19" dataRef="source19"/><ph id="source20" dataRef="source20"/>1.';
        $expected = 'Hi <ph id="source1" ctype="'
            . CTypeEnum::PH_DATA_REF->value . '" equiv-text="base64:e1JpZGVyIEZpcnN0IE5hbWV9" x-orig="PHBoIGlkPSJzb3VyY2UxIiBkYXRhUmVmPSJzb3VyY2UxIi8+"/>,<ph id="source2" ctype="'
            . CTypeEnum::PH_DATA_REF->value . '" equiv-text="base64:JmFtcDtsdDtkaXYmYW1wO2d0Ow==" x-orig="PHBoIGlkPSJzb3VyY2UyIiBkYXRhUmVmPSJzb3VyY2UyIi8+"/><ph id="source3" ctype="'
            . CTypeEnum::PH_DATA_REF->value . '" equiv-text="base64:JmFtcDtsdDticiZhbXA7Z3Q7" x-orig="PHBoIGlkPSJzb3VyY2UzIiBkYXRhUmVmPSJzb3VyY2UzIi8+"/><ph id="source4" ctype="'
            . CTypeEnum::PH_DATA_REF->value . '" equiv-text="base64:JmFtcDtsdDsvZGl2JmFtcDtndDs=" x-orig="PHBoIGlkPSJzb3VyY2U0IiBkYXRhUmVmPSJzb3VyY2U0Ii8+"/><ph id="source5" ctype="'
            . CTypeEnum::PH_DATA_REF->value . '" equiv-text="base64:JmFtcDtsdDtkaXYmYW1wO2d0Ow==" x-orig="PHBoIGlkPSJzb3VyY2U1IiBkYXRhUmVmPSJzb3VyY2U1Ii8+"/>Thanks for reaching out.<ph id="source6" ctype="'
            . CTypeEnum::PH_DATA_REF->value . '" equiv-text="base64:JmFtcDtsdDsvZGl2JmFtcDtndDs=" x-orig="PHBoIGlkPSJzb3VyY2U2IiBkYXRhUmVmPSJzb3VyY2U2Ii8+"/><ph id="source7" ctype="'
            . CTypeEnum::PH_DATA_REF->value . '" equiv-text="base64:JmFtcDtsdDtkaXYmYW1wO2d0Ow==" x-orig="PHBoIGlkPSJzb3VyY2U3IiBkYXRhUmVmPSJzb3VyY2U3Ii8+"/><ph id="source8" ctype="'
            . CTypeEnum::PH_DATA_REF->value . '" equiv-text="base64:JmFtcDtsdDticiZhbXA7Z3Q7" x-orig="PHBoIGlkPSJzb3VyY2U4IiBkYXRhUmVmPSJzb3VyY2U4Ii8+"/><ph id="source9" ctype="'
            . CTypeEnum::PH_DATA_REF->value . '" equiv-text="base64:JmFtcDtsdDsvZGl2JmFtcDtndDs=" x-orig="PHBoIGlkPSJzb3VyY2U5IiBkYXRhUmVmPSJzb3VyY2U5Ii8+"/><ph id="source10" ctype="'
            . CTypeEnum::PH_DATA_REF->value . '" equiv-text="base64:JmFtcDtsdDtkaXYmYW1wO2d0Ow==" x-orig="PHBoIGlkPSJzb3VyY2UxMCIgZGF0YVJlZj0ic291cmNlMTAiLz4="/>Vouchers can be used to treat customers or employees by covering the cost of rides and meals.<ph id="source11" ctype="'
            . CTypeEnum::PH_DATA_REF->value . '" equiv-text="base64:JmFtcDtsdDsvZGl2JmFtcDtndDs=" x-orig="PHBoIGlkPSJzb3VyY2UxMSIgZGF0YVJlZj0ic291cmNlMTEiLz4="/><ph id="source12" ctype="'
            . CTypeEnum::PH_DATA_REF->value . '" equiv-text="base64:JmFtcDtsdDtkaXYmYW1wO2d0Ow==" x-orig="PHBoIGlkPSJzb3VyY2UxMiIgZGF0YVJlZj0ic291cmNlMTIiLz4="/><ph id="source13" ctype="'
            . CTypeEnum::PH_DATA_REF->value . '" equiv-text="base64:JmFtcDtsdDticiZhbXA7Z3Q7" x-orig="PHBoIGlkPSJzb3VyY2UxMyIgZGF0YVJlZj0ic291cmNlMTMiLz4="/><ph id="source14" ctype="'
            . CTypeEnum::PH_DATA_REF->value . '" equiv-text="base64:JmFtcDtsdDsvZGl2JmFtcDtndDs=" x-orig="PHBoIGlkPSJzb3VyY2UxNCIgZGF0YVJlZj0ic291cmNlMTQiLz4="/><ph id="source15" ctype="'
            . CTypeEnum::PH_DATA_REF->value . '" equiv-text="base64:JmFtcDtsdDtkaXYmYW1wO2d0Ow==" x-orig="PHBoIGlkPSJzb3VyY2UxNSIgZGF0YVJlZj0ic291cmNlMTUiLz4="/>To start creating vouchers:<ph id="source16" ctype="'
            . CTypeEnum::PH_DATA_REF->value . '" equiv-text="base64:JmFtcDtsdDsvZGl2JmFtcDtndDs=" x-orig="PHBoIGlkPSJzb3VyY2UxNiIgZGF0YVJlZj0ic291cmNlMTYiLz4="/><ph id="source17" ctype="'
            . CTypeEnum::PH_DATA_REF->value . '" equiv-text="base64:JmFtcDtsdDtkaXYmYW1wO2d0Ow==" x-orig="PHBoIGlkPSJzb3VyY2UxNyIgZGF0YVJlZj0ic291cmNlMTciLz4="/><ph id="source18" ctype="'
            . CTypeEnum::PH_DATA_REF->value . '" equiv-text="base64:JmFtcDtsdDticiZhbXA7Z3Q7" x-orig="PHBoIGlkPSJzb3VyY2UxOCIgZGF0YVJlZj0ic291cmNlMTgiLz4="/><ph id="source19" ctype="'
            . CTypeEnum::PH_DATA_REF->value . '" equiv-text="base64:JmFtcDtsdDsvZGl2JmFtcDtndDs=" x-orig="PHBoIGlkPSJzb3VyY2UxOSIgZGF0YVJlZj0ic291cmNlMTkiLz4="/><ph id="source20" ctype="'
            . CTypeEnum::PH_DATA_REF->value . '" equiv-text="base64:JmFtcDtsdDtkaXYmYW1wO2d0Ow==" x-orig="PHBoIGlkPSJzb3VyY2UyMCIgZGF0YVJlZj0ic291cmNlMjAiLz4="/>1.';

        $dataReplacer = new DataRefReplacer($map);
        $this->assertEquals($expected, $dataReplacer->replace($string));
        $this->assertEquals($string, $dataReplacer->restore($expected));
    }

    #[Test]
    public function test_can_replace_sc_and_ec_tags_with_dataref(): void
    {
        $map = [
            'd1' => '<b>',
            'd2' => '</b>',
        ];

        $string = '<sc dataRef="d1" id="1"/><ec dataRef="d2" id="2" startRef="1"/>';
        $expected = '<ph id="1" ctype="' . CTypeEnum::SC_DATA_REF->value
            . '" equiv-text="base64:' . base64_encode($map['d1']) . '" x-orig="'
            . base64_encode('<sc dataRef="d1" id="1"/>') . '"/>'
            . '<ph id="2" ctype="' . CTypeEnum::EC_DATA_REF->value
            . '" equiv-text="base64:' . base64_encode($map['d2']) . '" x-orig="'
            . base64_encode('<ec dataRef="d2" id="2" startRef="1"/>') . '"/>';

        $dataReplacer = new DataRefReplacer($map);

        $this->assertEquals($expected, $dataReplacer->replace($string));
        $this->assertEquals($string, $dataReplacer->restore($expected));
    }

    #[Test]
    public function test_can_replace_opening_pc_with_missing_data_ref_start(): void
    {
        $map = [
            'd1' => 'X',
        ];

        $string = '<pc id="d1" dataRefEnd="d1">x</pc>';
        $expected = '<ph id="d1_1" ctype="' . CTypeEnum::PC_OPEN_DATA_REF->value
            . '" equiv-text="base64:' . base64_encode($map['d1']) . '" x-orig="'
            . base64_encode('<pc id="d1" dataRefEnd="d1">') . '"/>x<ph id="d1_2" ctype="'
            . CTypeEnum::PC_CLOSE_DATA_REF->value . '" equiv-text="base64:' . base64_encode($map['d1'])
            . '" x-orig="' . base64_encode('</pc>') . '"/>';

        $dataReplacer = new DataRefReplacer($map);

        $this->assertEquals($expected, $dataReplacer->replace($string));
        $this->assertEquals($string, $dataReplacer->restore($expected));
    }

    #[Test]
    public function test_can_replace_self_closed_pc_tag_with_dataref_start(): void
    {
        $map = [
            'd1' => 'Hello',
        ];

        $string = '<pc id="d1" dataRefStart="d1"/>';
        $expected = '<ph id="d1_1" ctype="' . CTypeEnum::PC_SELF_CLOSE_DATA_REF->value
            . '" equiv-text="base64:' . base64_encode($map['d1']) . '" x-orig="'
            . base64_encode($string) . '"/>';

        $dataReplacer = new DataRefReplacer($map);

        $this->assertEquals($expected, $dataReplacer->replace($string));
        $this->assertEquals($string, $dataReplacer->restore($expected));
    }

    #[Test]
    public function test_restore_returns_input_when_map_is_empty(): void
    {
        $dataReplacer = new DataRefReplacer([]);
        $string = '<ph id="x" ctype="' . CTypeEnum::PH_DATA_REF->value
            . '" equiv-text="base64:YQ==" x-orig="PHBoIGlkPSJ4IiBkYXRhUmVmPSJ4Ii8+"/>';

        $this->assertSame($string, $dataReplacer->restore($string));
    }

    #[Test]
    public function test_restore_recurses_into_children_nodes(): void
    {
        $dataReplacer = new DataRefReplacer(['x' => 'a']);
        $inner = '<ph id="x" ctype="' . CTypeEnum::PH_DATA_REF->value
            . '" equiv-text="base64:YQ==" x-orig="' . base64_encode('<ph id="x" dataRef="x"/>') . '"/>';
        $string = '<g>' . $inner . '</g>';
        $expected = '<g><ph id="x" dataRef="x"/></g>';

        $this->assertSame($expected, $dataReplacer->restore($string));
    }

    #[Test]
    public function test_can_replace_ph_with_empty_string_values_in_original_map(): void
    {
        $map = [
            'd1' => '',
        ];

        $dataReplacer = new DataRefReplacer($map);
        $string = '<ph dataRef="d1" id="d1"/>';
        $expected = '<ph id="d1" ctype="' . CTypeEnum::PH_DATA_REF->value
            . '" equiv-text="base64:TlVMTA==" x-orig="' . base64_encode($string) . '"/>';

        $this->assertEquals($expected, $dataReplacer->replace($string));
        $this->assertEquals($string, $dataReplacer->restore($expected));
    }


    /**
     * A segment can reach here with an opening tag and no closing one: the parser refuses
     * it, and replace() answers with the string it was given rather than letting the
     * failure escape into the pipeline.
     */
    #[Test]
    public function returns_the_original_string_when_the_segment_cannot_be_parsed(): void
    {
        $dataReplacer = new DataRefReplacer(['d1' => 'a']);

        $unparseable = '<pc id="1" dataRefStart="d1">no closing tag';

        $this->assertEquals($unparseable, $dataReplacer->replace($unparseable));
    }

    /**
     * XLIFF 2.0 inline codes show disp, else equiv, else the dataRef value
     */
    #[Test]
    public function ph_shows_disp_then_equiv_then_data_ref_value(): void
    {
        $dataReplacer = new DataRefReplacer(['d1' => '&lt;br/&gt;']);

        $cases = [
            '<ph id="1" dataRef="d1" disp="[Name]"/>' => '[Name]',
            '<ph id="1" dataRef="d1" equiv="NAME"/>' => 'NAME',
            '<ph id="1" dataRef="d1" disp="[Name]" equiv="NAME"/>' => '[Name]',
            '<ph id="1" dataRef="d1" disp="" equiv="NAME"/>' => 'NAME',
            '<ph id="1" dataRef="d1"/>' => '&lt;br/&gt;',
        ];

        foreach ($cases as $string => $displayValue) {
            $expected = '<ph id="1" ctype="' . CTypeEnum::PH_DATA_REF->value
                . '" equiv-text="base64:' . base64_encode($displayValue) . '" x-orig="' . base64_encode($string) . '"/>';

            $this->assertEquals($expected, $dataReplacer->replace($string), $string);
            $this->assertEquals($string, $dataReplacer->restore($expected), $string);
        }
    }

    #[Test]
    public function sc_and_ec_show_disp_or_equiv(): void
    {
        $dataReplacer = new DataRefReplacer(['d1' => '&lt;i&gt;', 'd2' => '&lt;/i&gt;']);

        $string = '<sc id="1" dataRef="d1" disp="[i]"/>text<ec id="2" startRef="1" dataRef="d2" equiv="/i"/>';
        $expected = '<ph id="1" ctype="' . CTypeEnum::SC_DATA_REF->value
            . '" equiv-text="base64:' . base64_encode('[i]') . '" x-orig="' . base64_encode('<sc id="1" dataRef="d1" disp="[i]"/>') . '"/>text'
            . '<ph id="2" ctype="' . CTypeEnum::EC_DATA_REF->value
            . '" equiv-text="base64:' . base64_encode('/i') . '" x-orig="' . base64_encode('<ec id="2" startRef="1" dataRef="d2" equiv="/i"/>') . '"/>';

        $this->assertEquals($expected, $dataReplacer->replace($string));
        $this->assertEquals($string, $dataReplacer->restore($expected));
    }

    #[Test]
    public function pc_shows_disp_start_and_disp_end_on_the_right_tags(): void
    {
        $dataReplacer = new DataRefReplacer(['d1' => '&lt;b&gt;', 'd2' => '&lt;/b&gt;', 'd3' => '&lt;i&gt;']);

        // the outer pc uses dispStart/dispEnd, the nested one falls back to equivStart/equivEnd and to the dataRef value
        $string = '<pc id="1" dataRefStart="d1" dataRefEnd="d2" dispStart="[b]" dispEnd="[/b]" equivStart="B">bold <pc id="2" dataRefStart="d3" equivStart="I">nested</pc></pc>';
        $expected = '<ph id="1_1" ctype="' . CTypeEnum::PC_OPEN_DATA_REF->value
            . '" equiv-text="base64:' . base64_encode('[b]') . '" x-orig="' . base64_encode('<pc id="1" dataRefStart="d1" dataRefEnd="d2" dispStart="[b]" dispEnd="[/b]" equivStart="B">') . '"/>bold '
            . '<ph id="2_1" ctype="' . CTypeEnum::PC_OPEN_DATA_REF->value
            . '" equiv-text="base64:' . base64_encode('I') . '" x-orig="' . base64_encode('<pc id="2" dataRefStart="d3" equivStart="I">') . '"/>nested'
            . '<ph id="2_2" ctype="' . CTypeEnum::PC_CLOSE_DATA_REF->value
            . '" equiv-text="base64:' . base64_encode('&lt;i&gt;') . '" x-orig="PC9wYz4="/>'
            . '<ph id="1_2" ctype="' . CTypeEnum::PC_CLOSE_DATA_REF->value
            . '" equiv-text="base64:' . base64_encode('[/b]') . '" x-orig="PC9wYz4="/>';

        $this->assertEquals($expected, $dataReplacer->replace($string));
        $this->assertEquals($string, $dataReplacer->restore($expected));
    }

    #[Test]
    public function self_closed_pc_shows_disp_start(): void
    {
        $dataReplacer = new DataRefReplacer(['d1' => '&lt;img/&gt;']);

        $string = 'Image: <pc id="1" dataRefStart="d1" dispStart="[img]"/>';
        $expected = 'Image: <ph id="1_1" ctype="' . CTypeEnum::PC_SELF_CLOSE_DATA_REF->value
            . '" equiv-text="base64:' . base64_encode('[img]') . '" x-orig="' . base64_encode('<pc id="1" dataRefStart="d1" dispStart="[img]"/>') . '"/>';

        $this->assertEquals($expected, $dataReplacer->replace($string));
        $this->assertEquals($string, $dataReplacer->restore($expected));
    }

    /**
     * disp/equiv values must be encoded like the <originalData> values of the dataRef map (see matecat/xliff-parser)
     */
    #[Test]
    public function display_values_are_encoded_like_original_data(): void
    {
        $this->assertEquals('&lt;p class="x"&gt;', DataRefReplacer::getDisplayValue(['disp' => '<p class="x">'], 'disp', 'equiv'));
        $this->assertEquals('a &amp; b', DataRefReplacer::getDisplayValue(['disp' => 'a & b'], 'disp', 'equiv'));
        $this->assertEquals('&lt;/p&gt;', DataRefReplacer::getDisplayValue(['dispEnd' => '&lt;/p&gt;'], 'dispEnd', 'equivEnd'));
        $this->assertEquals('&lt;b&gt;', DataRefReplacer::getDisplayValue(['equiv' => '&amp;lt;b&amp;gt;'], 'disp', 'equiv'));
        $this->assertNull(DataRefReplacer::getDisplayValue(['disp' => '', 'equiv' => ''], 'disp', 'equiv'));
        $this->assertNull(DataRefReplacer::getDisplayValue(['id' => '1'], 'disp', 'equiv'));

        // XML escaped attribute in the segment
        $dataReplacer = new DataRefReplacer(['d1' => 'x']);
        $string = '<ph id="1" dataRef="d1" disp="&lt;b&gt; &amp; &quot;c&quot;"/>';
        $expected = '<ph id="1" ctype="' . CTypeEnum::PH_DATA_REF->value
            . '" equiv-text="base64:' . base64_encode('&lt;b&gt; &amp; "c"') . '" x-orig="' . base64_encode($string) . '"/>';

        $this->assertEquals($expected, $dataReplacer->replace($string));
        $this->assertEquals($string, $dataReplacer->restore($expected));
    }

    /**
     * Expected outputs are the ones of v4.1.1 (before disp/equiv support)
     *
     * @return array<string,array{string,string}>
     */
    public static function displayValuesInputsProvider(): array
    {
        return [
            'ph with disp' => [
                '<ph id="1" dataRef="d3" disp="[Name]"/>',
                '<ph id="1" ctype="x-ph_data_ref" equiv-text="base64:e25hbWV9" x-orig="PHBoIGlkPSIxIiBkYXRhUmVmPSJkMyIgZGlzcD0iW05hbWVdIi8+"/>',
            ],
            'ph with equiv' => [
                '<ph id="1" dataRef="d3" equiv="NAME"/>',
                '<ph id="1" ctype="x-ph_data_ref" equiv-text="base64:e25hbWV9" x-orig="PHBoIGlkPSIxIiBkYXRhUmVmPSJkMyIgZXF1aXY9Ik5BTUUiLz4="/>',
            ],
            'ph with disp and equiv' => [
                '<ph id="1" dataRef="d3" disp="[Name]" equiv="NAME"/>',
                '<ph id="1" ctype="x-ph_data_ref" equiv-text="base64:e25hbWV9" x-orig="PHBoIGlkPSIxIiBkYXRhUmVmPSJkMyIgZGlzcD0iW05hbWVdIiBlcXVpdj0iTkFNRSIvPg=="/>',
            ],
            'sc and ec' => [
                '<sc id="1" dataRef="d1" disp="[b]"/>bold<ec id="2" startRef="1" dataRef="d2" equiv="/b"/>',
                '<ph id="1" ctype="x-sc_data_ref" equiv-text="base64:Jmx0O2ImZ3Q7" x-orig="PHNjIGlkPSIxIiBkYXRhUmVmPSJkMSIgZGlzcD0iW2JdIi8+"/>bold<ph id="2" ctype="x-ec_data_ref" equiv-text="base64:Jmx0Oy9iJmd0Ow==" x-orig="PGVjIGlkPSIyIiBzdGFydFJlZj0iMSIgZGF0YVJlZj0iZDIiIGVxdWl2PSIvYiIvPg=="/>',
            ],
            'pc with dispStart and equivEnd' => [
                '<pc id="1" dataRefStart="d1" dataRefEnd="d2" dispStart="[b]" equivEnd="B">bold</pc>',
                '<ph id="1_1" ctype="x-pc_open_data_ref" equiv-text="base64:Jmx0O2ImZ3Q7" x-orig="PHBjIGlkPSIxIiBkYXRhUmVmU3RhcnQ9ImQxIiBkYXRhUmVmRW5kPSJkMiIgZGlzcFN0YXJ0PSJbYl0iIGVxdWl2RW5kPSJCIj4="/>bold<ph id="1_2" ctype="x-pc_close_data_ref" equiv-text="base64:Jmx0Oy9iJmd0Ow==" x-orig="PC9wYz4="/>',
            ],
            // v4.1.1 left this opening <pc> unconverted: it is converted now, still with the dataRef value
            'pc with a slash in an attribute' => [
                '<pc id="1" dataRefStart="d1" dataRefEnd="d2" dispStart="[b]" dispEnd="[/b]">bold</pc>',
                '<ph id="1_1" ctype="x-pc_open_data_ref" equiv-text="base64:Jmx0O2ImZ3Q7" x-orig="PHBjIGlkPSIxIiBkYXRhUmVmU3RhcnQ9ImQxIiBkYXRhUmVmRW5kPSJkMiIgZGlzcFN0YXJ0PSJbYl0iIGRpc3BFbmQ9IlsvYl0iPg=="/>bold<ph id="1_2" ctype="x-pc_close_data_ref" equiv-text="base64:Jmx0Oy9iJmd0Ow==" x-orig="PC9wYz4="/>',
            ],
            'self-closed pc' => [
                '<pc id="1" dataRefStart="d1" dispStart="[b]"/>',
                '<ph id="1_1" ctype="x-pc_sc_data_ref" equiv-text="base64:Jmx0O2ImZ3Q7" x-orig="PHBjIGlkPSIxIiBkYXRhUmVmU3RhcnQ9ImQxIiBkaXNwU3RhcnQ9IltiXSIvPg=="/>',
            ],
            'nested pc' => [
                '<pc id="1" dataRefStart="d1" dataRefEnd="d2" equivStart="B"><pc id="2" dataRefStart="d3" dispStart="[n]">x</pc></pc>',
                '<ph id="1_1" ctype="x-pc_open_data_ref" equiv-text="base64:Jmx0O2ImZ3Q7" x-orig="PHBjIGlkPSIxIiBkYXRhUmVmU3RhcnQ9ImQxIiBkYXRhUmVmRW5kPSJkMiIgZXF1aXZTdGFydD0iQiI+"/><ph id="2_1" ctype="x-pc_open_data_ref" equiv-text="base64:e25hbWV9" x-orig="PHBjIGlkPSIyIiBkYXRhUmVmU3RhcnQ9ImQzIiBkaXNwU3RhcnQ9IltuXSI+"/>x<ph id="2_2" ctype="x-pc_close_data_ref" equiv-text="base64:e25hbWV9" x-orig="PC9wYz4="/><ph id="1_2" ctype="x-pc_close_data_ref" equiv-text="base64:Jmx0Oy9iJmd0Ow==" x-orig="PC9wYz4="/>',
            ],
        ];
    }

    /**
     * Without display values equiv-text holds the dataRef value, as in v4.1.1, so that export QA and segment hashes
     * do not depend on disp/equiv
     */
    #[Test]
    #[DataProvider('displayValuesInputsProvider')]
    public function without_display_values_the_output_is_the_one_before_disp_support(string $string, string $expected): void
    {
        $dataReplacer = new DataRefReplacer(['d1' => '&lt;b&gt;', 'd2' => '&lt;/b&gt;', 'd3' => '{name}'], false);

        $this->assertEquals($expected, $dataReplacer->replace($string));
        $this->assertEquals($string, $dataReplacer->restore($expected));
    }

    /**
     * Export QA compares source and target equiv-text one by one: a missing or localized disp in the target must not be a mismatch
     */
    #[Test]
    public function without_display_values_source_and_target_tags_have_the_same_equiv_text(): void
    {
        $map = ['d1' => '{name}', 'd2' => '&lt;b&gt;', 'd3' => '&lt;/b&gt;'];
        $equivTexts = function (DataRefReplacer $dataReplacer, string $string): array {
            preg_match_all('/equiv-text="([^"]*)"/', $dataReplacer->replace($string), $matches);

            return $matches[1];
        };

        $source = 'Hello <ph id="1" dataRef="d1" disp="[Name]"/>, <pc id="2" dataRefStart="d2" dataRefEnd="d3" dispStart="[b]" dispEnd="[/b]">bold</pc>';
        $targets = [
            'missing disp' => 'Ciao <ph id="1" dataRef="d1"/>, <pc id="2" dataRefStart="d2" dataRefEnd="d3">grassetto</pc>',
            'localized disp' => 'Ciao <ph id="1" dataRef="d1" disp="[Nome]"/>, <pc id="2" dataRefStart="d2" dataRefEnd="d3" dispStart="[g]" dispEnd="[/g]">grassetto</pc>',
        ];

        $dataReplacer = new DataRefReplacer($map, false);
        $displayValuesReplacer = new DataRefReplacer($map);

        foreach ($targets as $case => $target) {
            $this->assertEquals($equivTexts($dataReplacer, $source), $equivTexts($dataReplacer, $target), $case);
            // the editor (default) shows the tag own disp, so here they differ
            $this->assertNotEquals($equivTexts($displayValuesReplacer, $source), $equivTexts($displayValuesReplacer, $target), $case);
        }
    }

    /**
     * Before the fix, an opening <pc> with a slash in an attribute value stayed unconverted without display values:
     * identical source and target tags then looked different to export QA, and the translation was not exported
     */
    #[Test]
    public function without_display_values_identical_pc_tags_with_a_slash_in_an_attribute_are_converted_alike(): void
    {
        $dataReplacer = new DataRefReplacer(['d2' => '&lt;b&gt;', 'd3' => '&lt;/b&gt;'], false);
        $pc = '<pc id="2" dataRefStart="d2" dataRefEnd="d3" dispStart="[b]" dispEnd="[/b]">%s</pc>';

        $source = $dataReplacer->replace(sprintf('A %s word', sprintf($pc, 'bold')));
        $target = $dataReplacer->replace(sprintf('Una parola %s', sprintf($pc, 'grassetto')));

        $this->assertStringNotContainsString('<pc ', $source);
        $this->assertStringNotContainsString('<pc ', $target);

        preg_match_all('/<ph [^>]*\/>/', $source, $sourceTags);
        preg_match_all('/<ph [^>]*\/>/', $target, $targetTags);
        $this->assertCount(2, $sourceTags[0]);
        $this->assertEquals($sourceTags[0], $targetTags[0]);
    }

    /**
     * Segments with the same disp but a different originalData must not get the same equiv-text (and hash)
     */
    #[Test]
    public function without_display_values_equal_disp_with_different_data_ref_values_differ(): void
    {
        $string = '<ph id="1" dataRef="d1" disp="[x]"/>';

        $this->assertNotEquals(
            (new DataRefReplacer(['d1' => '&lt;br/&gt;'], false))->replace($string),
            (new DataRefReplacer(['d1' => '&lt;hr/&gt;'], false))->replace($string)
        );
        $this->assertEquals(
            (new DataRefReplacer(['d1' => '&lt;br/&gt;']))->replace($string),
            (new DataRefReplacer(['d1' => '&lt;hr/&gt;']))->replace($string)
        );
    }

    /**
     * The original tag is restored verbatim from x-orig: "$n", "${n}" and "\n" in an attribute are not backreferences.
     *
     * @return array<string,array{array<string,string>,string}>
     */
    public static function originalTagsWithBackreferenceLikeValuesProvider(): array
    {
        return [
            'ph disp $50' => [['d1' => '%{Custom.creditAmount|none}'], 'Credit of <ph id="d1-1" dataRef="d1" disp="$50"/>.'],
            'ph disp $1' => [['d1' => '&lt;br/&gt;'], '<ph id="1" dataRef="d1" disp="$1"/>'],
            'ph disp $0' => [['d1' => '&lt;br/&gt;'], '<ph id="1" dataRef="d1" disp="$0"/>'],
            'ph disp ${1}' => [['d1' => '&lt;br/&gt;'], '<ph id="1" dataRef="d1" disp="${1}"/>'],
            'ph equiv \1' => [['d1' => '&lt;br/&gt;'], '<ph id="1" dataRef="d1" equiv="\1"/>'],
            'ph disp with a path' => [['d1' => '&lt;br/&gt;'], '<ph id="1" dataRef="d1" disp="C:\\path\\0"/>'],
            'sc and ec' => [
                ['d1' => '&lt;i&gt;', 'd2' => '&lt;/i&gt;'],
                '<sc id="1" dataRef="d1" disp="$1"/>text<ec id="2" startRef="1" dataRef="d2" equiv="\2"/>',
            ],
            'pc' => [
                ['d1' => '&lt;b&gt;', 'd2' => '&lt;/b&gt;'],
                '<pc id="1" dataRefStart="d1" dataRefEnd="d2" dispStart="$1" dispEnd="${2}">bold</pc>',
            ],
        ];
    }

    #[Test]
    #[DataProvider('originalTagsWithBackreferenceLikeValuesProvider')]
    public function restore_keeps_backreference_like_attribute_values(array $map, string $string): void
    {
        $dataReplacer = new DataRefReplacer($map);

        $this->assertEquals($string, $dataReplacer->restore($dataReplacer->replace($string)));
    }

    /**
     * The tag the editor sends when a user puts back the source tag (disp="$50") in the target
     */
    #[Test]
    public function restore_keeps_a_dollar_disp_sent_by_the_editor(): void
    {
        $dataRef = 'cv-91d19b91c10f8f0cb75e6049afa9f47d9e775c388ffa8392682685c5f3a4f49c';
        $original = '<ph dataRef="' . $dataRef . '" disp="$50" id="' . $dataRef . '-1"/>';
        $dataReplacer = new DataRefReplacer([$dataRef => '%{Custom.creditAmount|none}']);

        $fromTheEditor = 'Vas a recibir un crédito de hasta <ph id="' . $dataRef . '-1" ctype="' . CTypeEnum::PH_DATA_REF->value
            . '" equiv-text="base64:' . base64_encode('$50') . '" x-orig="' . base64_encode($original) . '"/>*';

        $this->assertEquals('Vas a recibir un crédito de hasta ' . $original . '*', $dataReplacer->restore($fromTheEditor));
    }

    /**
     * Tags are matched on the raw string: an attribute value is never compared with the re-serialization of the XML parser,
     * which writes non-ASCII characters as character references, double quotes and single spaces.
     *
     * @return array<string,array{array<string,string>,string,int}>
     */
    public static function rawTagSpellingsProvider(): array
    {
        $map = ['d1' => '&lt;a href="x"&gt;', 'd2' => '&lt;/a&gt;'];

        return [
            'ph disp with raw UTF-8' => [$map, 'Rules at <ph dataRef="d1" disp="Condomínio" id="d1-1"/>.', 1],
            'ph disp with a hex reference' => [$map, 'Rules at <ph dataRef="d1" disp="Condom&#xED;nio" id="d1-1"/>.', 1],
            'ph disp with a decimal reference' => [$map, 'Rules at <ph dataRef="d1" disp="Condom&#237;nio" id="d1-1"/>.', 1],
            'ph with single quotes' => [$map, "Rules at <ph dataRef='d1' disp='Condomínio' id='d1-1'/>.", 1],
            'ph with extra spaces' => [$map, 'Rules at <ph  dataRef="d1"   disp="Condomínio" id="d1-1" />.', 1],
            'ph with a non-ASCII id' => [$map, 'Rules at <ph dataRef="d1" id="ñ1"/>.', 1],
            'ph with escaped characters in the id' => [$map, "Rules at <ph dataRef='d1' id='a\"b&amp;c&lt;d'/>.", 1],
            'ph without disp, the same tag twice' => [$map, '<ph dataRef="d1" equiv="à" id="1"/> and <ph dataRef="d1" equiv="à" id="1"/>', 2],
            'sc and ec' => [$map, '<sc id="1" dataRef="d1" disp="Condomínio"/>text<ec id="2" startRef="1" dataRef="d2" disp="fim é"/>', 2],
            'self-closed pc' => [$map, 'Rules at <pc id="1" dataRefStart="d1" dispStart="Condomínio"/>.', 1],
            'pc pair' => [$map, '<pc id="1" dataRefStart="d1" dataRefEnd="d2" dispStart="início" dispEnd="fim">Condomínio</pc>', 2],
            'empty pc pair' => [$map, 'a <pc id="1" dataRefStart="d1" dataRefEnd="d2" dispStart="início"></pc> b', 2],
            'nested pc pairs' => [
                $map,
                '<pc id="1" dataRefStart="d1" dataRefEnd="d2">a <pc id="2" dataRefStart="d1" dataRefEnd="d2" dispEnd="fé">b</pc> c</pc>',
                4,
            ],
        ];
    }

    #[Test]
    #[DataProvider('rawTagSpellingsProvider')]
    public function replace_converts_every_spelling_of_a_tag_and_restore_gives_it_back_verbatim(array $map, string $string, int $tags): void
    {
        foreach ([true, false] as $useDisplayValues) {
            $dataReplacer = new DataRefReplacer($map, $useDisplayValues);
            $replaced = $dataReplacer->replace($string);

            $this->assertSame($tags, substr_count($replaced, 'x-orig="'), $replaced);
            $this->assertStringNotContainsString('dataRef', $replaced);
            $this->assertSame($string, $dataReplacer->restore($replaced));
        }
    }

    /**
     * The tag of a segment converted from HTML: the original tag is kept byte by byte in x-orig and the disp is shown as it is
     */
    #[Test]
    public function replace_keeps_a_non_ascii_disp_in_x_orig_and_equiv_text(): void
    {
        $dataRef = 'cv-a9a15e7316b4a306e6c30b9eb806da070d9e53c6669af81de4e6e27e100551dc';
        $original = '<ph dataRef="' . $dataRef . '" disp="Condomínio Ritmos da Barra New Jazz" id="' . $dataRef . '-1"/>';
        $dataReplacer = new DataRefReplacer([$dataRef => '&lt;a href="https://example.com"&gt;Condomínio&lt;/a&gt;']);

        $expected = 'Important: Updated community rules at <ph id="' . $dataRef . '-1" ctype="' . CTypeEnum::PH_DATA_REF->value
            . '" equiv-text="base64:' . base64_encode('Condomínio Ritmos da Barra New Jazz') . '" x-orig="' . base64_encode($original) . '"/>';

        $this->assertSame($expected, $dataReplacer->replace('Important: Updated community rules at ' . $original));
    }

    /**
     * A disp is shown by the editor, so its markup is always escaped: a double escaped entity next to it decodes once
     * and must not switch the escaping off
     *
     * @return array<string, array{string, string}>
     */
    public static function dispMarkupProvider(): array
    {
        return [
            'markup'                                => ['&lt;img src=x onerror=alert(1)&gt;', '&lt;img src=x onerror=alert(1)&gt;'],
            'markup next to a double escaped entity' => [
                '&lt;img src=x onerror=alert(1)&gt; &amp;amp;lt;',
                '&lt;img src=x onerror=alert(1)&gt; &lt;',
            ],
            'double escaped markup'                 => ['&amp;lt;b&amp;gt;', '&lt;b&gt;'],
            'double escaped ampersand'              => ['Tom &amp;amp; Jerry', 'Tom &amp; Jerry'],
            'plain ampersand'                       => ['Tom &amp; Jerry', 'Tom &amp; Jerry'],
            'double escaped apostrophe'             => ['it&amp;amp;apos;s', 'it&apos;s'],
            'apostrophe next to markup'             => ['&lt;b&gt; it&amp;amp;apos;s', '&lt;b&gt; it&apos;s'],
            'literal HTML5-only entity name'        => ['&amp;angle;', '&amp;angle;'],
        ];
    }

    #[Test]
    #[DataProvider('dispMarkupProvider')]
    public function the_disp_shown_in_the_editor_never_carries_live_markup(string $disp, string $expectedEquivText): void
    {
        $original = '<ph id="1" dataRef="d1" disp="' . $disp . '"/>';
        $dataReplacer = new DataRefReplacer(['d1' => '&lt;br/&gt;']);

        $replaced = $dataReplacer->replace($original);

        $this->assertSame(
            '<ph id="1" ctype="' . CTypeEnum::PH_DATA_REF->value . '" equiv-text="base64:' . base64_encode($expectedEquivText)
            . '" x-orig="' . base64_encode($original) . '"/>',
            $replaced
        );
        $this->assertSame($original, $dataReplacer->restore($replaced));
    }

    /**
     * XML allows whitespace before the closing bracket of an end tag: the pair must still be converted as a whole
     */
    #[Test]
    public function a_pc_pair_whose_closing_tag_has_whitespace_before_the_bracket_is_converted_and_restored(): void
    {
        $dataReplacer = new DataRefReplacer(['d1' => 'x']);
        $original = "<pc id=\"1\" dataRefStart=\"d1\">x</pc \t>";

        $replaced = $dataReplacer->replace($original);

        $this->assertStringNotContainsString('</pc', $replaced);
        $this->assertStringContainsString('ctype="' . CTypeEnum::PC_CLOSE_DATA_REF->value . '"', $replaced);
        $this->assertSame($original, $dataReplacer->restore($replaced));
    }

    #[Test]
    public function tags_written_in_a_comment_a_cdata_section_or_a_processing_instruction_are_left_as_text(): void
    {
        $dataReplacer = new DataRefReplacer(['d1' => '&lt;br/&gt;']);
        $text = '<!-- <ph dataRef="d1" id="1"/> <pc id="2" dataRefStart="d1"> --><![CDATA[<ph dataRef="d1"/></pc>]]>'
            . '<?note <ph dataRef="d1"/> <pc id="fake"> ?>';
        $tag = '<ph dataRef="d1" id="3"/>';

        $replaced = $dataReplacer->replace($text . $tag);

        $this->assertStringStartsWith($text . '<ph id="3" ctype="' . CTypeEnum::PH_DATA_REF->value . '"', $replaced);
        $this->assertSame($text . $tag, $dataReplacer->restore($replaced));
    }

    /**
     * A <pc> written in a processing instruction must not take the place of the real opening tag in the pairing
     */
    #[Test]
    public function a_pc_in_a_processing_instruction_does_not_break_the_pairing(): void
    {
        $dataReplacer = new DataRefReplacer(['d1' => 'x']);
        $string = '<pc id="1" dataRefStart="d1">x<?note <pc id="fake"> ?></pc>';

        $replaced = $dataReplacer->replace($string);

        $this->assertSame(2, substr_count($replaced, 'x-orig="'), $replaced);
        $this->assertStringContainsString('<?note <pc id="fake"> ?>', $replaced);
        $this->assertSame($string, $dataReplacer->restore($replaced));
    }

    private function getPcMapReplacer(): DataRefReplacer
    {
        return new DataRefReplacer(['d1' => '&lt;br/&gt;', 'd2' => '&lt;b&gt;', 'd3' => '&lt;/b&gt;']);
    }

    /**
     * A Matecat layer 2 <ph> with the given ctype and x-orig, between two words
     */
    private static function getLayer2Ph(string $ctype, string $xOrig): string
    {
        return 'a <ph id="1" ctype="' . $ctype . '" equiv-text="base64:eA==" x-orig="' . $xOrig . '"/> b';
    }

    /**
     * Runs $test with a lower pcre.backtrack_limit and the JIT off, then puts the settings back
     */
    private static function withBacktrackLimit(?int $backtrackLimit, callable $test): void
    {
        if ($backtrackLimit === null) {
            $test();

            return;
        }

        $jit = ini_get('pcre.jit');
        $limit = ini_get('pcre.backtrack_limit');

        try {
            ini_set('pcre.backtrack_limit', (string)$backtrackLimit);
            ini_set('pcre.jit', '0');
            $test();
        } finally {
            ini_set('pcre.jit', (string)$jit);
            ini_set('pcre.backtrack_limit', (string)$limit);
        }
    }

    /**
     * Every tag converts and the round trip holds: a long attribute area must not exhaust the PCRE JIT stack, a long
     * comment, CDATA section or processing instruction must not exhaust the backtrack limit (lowered here, so the
     * strings stay small)
     */
    #[Test]
    #[DataProvider('roundTripProvider')]
    public function every_tag_is_replaced_and_restored(string $string, int $expectedTags, ?int $backtrackLimit = null): void
    {
        $dataReplacer = $this->getPcMapReplacer();

        self::withBacktrackLimit($backtrackLimit, function () use ($dataReplacer, $string, $expectedTags): void {
            $replaced = $dataReplacer->replace($string);

            $this->assertSame($expectedTags, substr_count($replaced, 'x-orig="'));
            // replace() removes the control characters the file import and export remove
            $this->assertSame(RemoveDangerousChars::strip($string), $dataReplacer->restore($replaced));
        });
    }

    /**
     * @return array<string,array{0:string,1:int,2?:int}>
     */
    public static function roundTripProvider(): array
    {
        $content = str_repeat('x', 20000);

        return [
            'a long attribute area' => ['ok <ph id="9" dataRef="d1"/> <ph id="1"' . str_repeat(' ', 12000) . 'dataRef="d1"/> end', 2],
            'a long comment' => ['a <!--' . $content . '--> <ph id="1" dataRef="d1"/> <pc id="2" dataRefStart="d2" dataRefEnd="d3">b</pc>', 3, 10000],
            'a long CDATA section' => ['a <![CDATA[' . $content . ']]> <ph id="1" dataRef="d1"/>', 1, 10000],
            'a long processing instruction' => ['a <?pi ' . $content . '?> <ph id="1" dataRef="d1"/>', 1, 10000],
            'closing markers next to brackets' => ['a <!-- x -> - --> <![CDATA[ ]]]> <?pi ??> <ph id="1" dataRef="d1"/>', 1],
            'a ">" in a quoted value' => [
                'a <ph id="1" dataRef="d1" disp="x>y"/> <pc id="2" dataRefStart="d2" dataRefEnd="d3" dispStart="[b>" dispEnd="[/b]">b</pc >',
                3
            ],
            'a non-ASCII attribute name' => ['a <ph id="1" dataRef="d1" étiquette="x"/> b', 1],
            'a CJK attribute name' => ['a <ph id="1" dataRef="d1" 日本="x"/> b', 1],
            'a middle dot in an attribute name' => ['a <ph id="1" dataRef="d1" lab·el="x"/> b', 1],
            'a non-ASCII attribute name on a pc pair' => ['a <pc id="1" dataRefStart="d1" dataRefEnd="d1" étiquette="x">t</pc> b', 2],
            'a letter-number starting an attribute name' => ['a <ph id="1" dataRef="d1" Ⅻlabel="x"/> b', 1],
            'an undertie in an attribute name' => ['a <ph id="1" dataRef="d1" a‿b="x"/> b', 1],
            'an Arabic-Indic digit starting an attribute name' => ['a <ph id="1" dataRef="d1" ٣a="x"/> b', 1],
            'an ideographic comma starting an attribute name' => ['a <ph id="1" dataRef="d1" 、a="x"/> b', 1],
            'a zero width joiner in an attribute name' => ["a <ph id=\"1\" dataRef=\"d1\" a\u{200D}b=\"x\"/> b", 1],
            'a script P starting an attribute name' => ['a <ph id="1" dataRef="d1" ℘a="x"/> b', 1],
            'a non-ASCII namespace prefix' => ['a <ph id="1" dataRef="d1" xmlns:é="urn:test" é:label="x"/> b', 1],
            'spaces around "="' => ['a <ph id="1" dataRef = "d1"/> <pc id="2" dataRefStart' . "\t" . '=\'d2\' dataRefEnd="d3">b</pc> c', 3],
            'a zero width non-joiner in an attribute name' => ["a <ph id=\"1\" dataRef=\"d1\" a\u{200C}b=\"x\"/> b", 1],
            'an undeclared module prefix on a ph' => ['a <ph id="1" dataRef="d1" fs:fs="b"/> b', 1],
            'an undeclared module prefix on a pc pair' => ['a <pc id="1" dataRefStart="d2" dataRefEnd="d3" fs:fs="b">t</pc> b', 2],
            // a control character is not an XML character: restore() would refuse the tag, so it is not converted
            'a hex reference to a control character' => ['a <ph id="1" dataRef="d1" disp="x&#x1;y"/> b', 0],
            // a raw one (or a two-digit reference) is removed first, like the file import and export do: the tag is converted
            'a raw control character' => ["a <ph id=\"1\" dataRef=\"d1\" disp=\"x\x01y\"/> b", 1],
            'a two-digit hex reference to a control character' => ['a <ph id="1" dataRef="d1" disp="x&#x01;y"/> b', 1],
            'a raw control character in the text' => ["a\x01 <ph id=\"1\" dataRef=\"d1\"/> b", 1],
            'a raw control character on a pc pair' => ["a <pc id=\"1\" dataRefStart=\"d2\" dataRefEnd=\"d3\" dispStart=\"x\x01\">t</pc> b", 2],
            'a control character next to a convertible ph' => ['a <ph id="1" dataRef="d1"/> <ph id="2" dataRef="d1" disp="x&#x1;"/> b', 1],
            'a control character in a pc next to a convertible ph' => [
                'a <ph id="1" dataRef="d1"/> <pc id="2" dataRefStart="d2" dataRefEnd="d3" dispStart="&#x2;">t</pc> b',
                1
            ],
            'a control character in a pc nested in a convertible pc' => [
                "<pc id=\"1\" dataRefStart=\"d2\">a <pc id=\"2\" dataRefStart=\"d2\" equivStart=\"\x1F\">b</pc> c</pc>",
                4
            ],
            'a VT before the bracket of a closing pc' => ["a <ph id=\"1\" dataRef=\"d1\"/> <pc id=\"2\" dataRefStart=\"d2\">t</pc\x0B> b", 3],
            'a FF before the bracket of a closing pc' => ["a <pc id=\"2\" dataRefStart=\"d2\">t</pc\x0C> b", 2],
            'a control character in a no-dataRef pc next to a convertible ph' => ["a <ph id=\"1\" dataRef=\"d1\"/> <pc id=\"2\" dispStart=\"x\x01\">t</pc> b", 1],
            // a control character in the syntax of a closing pc, a comment, a CDATA section or a processing instruction:
            // the regexes must read the string XmlParser checked, or they miss that markup
            'a control character in a closing pc' => ["<pc id=\"1\" dataRefStart=\"d2\">t</pc\x01>", 2],
            'a control character in the name of a closing pc' => ["<pc id=\"1\" dataRefStart=\"d2\">t</p\x01c>", 2],
            'a DEL in a closing pc' => ["<pc id=\"1\" dataRefStart=\"d2\">t</pc\x7F>", 2],
            'a control character in a comment opener' => ["a <!\x01-- <ph id=\"1\" dataRef=\"d1\"/> --> b", 0],
            'a control character in a CDATA opener' => ["a <!\x01[CDATA[ <ph id=\"1\" dataRef=\"d1\"/> ]]> b", 0],
            'a control character in a processing instruction opener' => ["a <\x01?pi <ph id=\"1\" dataRef=\"d1\"/> ?> b", 0],
            'a pc in a comment with a control character in its opener' => [
                "<pc id=\"1\" dataRefStart=\"d2\">x<!-\x01- <pc id=\"fake\"> --></pc>",
                2
            ],
            // XmlParser also removes TAB, LF, CR and every reference to a control character, which strip() keeps:
            // in the syntax of a closing pc or a comment the segment is not well-formed, so it is left as it is
            'a TAB in the name of a closing pc' => ["<pc id=\"1\" dataRefStart=\"d2\">t</p\tc>", 0],
            'a LF in the name of a closing pc' => ["<pc id=\"1\" dataRefStart=\"d2\">t</p\nc>", 0],
            'a reference to a control character in a closing pc' => ['<pc id="1" dataRefStart="d2">t</pc&#x1;>', 0],
            'a reference to a LF in a closing pc' => ['<pc id="1" dataRefStart="d2">t</pc&#x0A;>', 0],
            'a TAB in a comment opener' => ["a <!\t-- <ph id=\"1\" dataRef=\"d1\"/> --> b", 0],
            'a reference to a control character in a comment opener' => ['a <!&#x1;-- <ph id="1" dataRef="d1"/> --> b', 0],
            'a TAB in a comment closer' => [
                "<pc id=\"1\" dataRefStart=\"d2\">x<!-- -\t-> </pc> <pc id=\"2\" dataRefStart=\"d2\"> -->y</pc>",
                0
            ],
            'a reference to a control character in a comment closer' => ['a <!-- -&#x1;-> <ph id="1" dataRef="d1"/> --> b', 0],
            'a TAB in a CDATA closer' => ["a <![CDATA[ ]\t]> <ph id=\"1\" dataRef=\"d1\"/> <![CDATA[ ]]> b", 0],
            'a TAB in a processing instruction closer' => ["a <?pi ?\t> <ph id=\"1\" dataRef=\"d1\"/> ?> b", 0],
            'a TAB in the name of an opening pc' => ["a <p\tc id=\"9\"> <pc id=\"1\" dataRefStart=\"d2\">t</pc> </pc> b", 0],
            'a LF between the attributes of a pc' => ["a <pc id=\"1\"\n  dataRefStart=\"d2\">t</pc> b", 2],
            'a TAB in a comment' => ["a <!-- x\ty --> <ph id=\"1\" dataRef=\"d1\"/> b", 1],
            'a reference split by a TAB in a closing pc' => ["<pc id=\"1\" dataRefStart=\"d2\">t</pc&#x\t1;>", 0],
            'a reference made by removing a nested one in a closing pc' => ['<pc id="1" dataRefStart="d2">t</pc&#x&#x1;2;> &#x2;', 0],
            // libxml reads U+1680 as part of the name: "pc\u{1680}" is another element, left as it is like on master
            'a Unicode space in the name of a pc pair' => ["<pc\u{1680} id=\"1\" dataRefStart=\"d2\">t</pc\u{1680}> <ph id=\"2\" dataRef=\"d1\"/>", 1],
            'a Unicode space in the name of a ph' => ["a <ph\u{1680} dataRef=\"d1\"/> b <ph id=\"2\" dataRef=\"d1\"/>", 1],
            'a Unicode space in the name of a self-closed pc' => ["<pc\u{1680} id=\"1\" dataRefStart=\"d2\"/>", 0],
            'a raw TAB in an attribute value' => ["<ph id=\"1\" dataRef=\"d1\" disp=\"a\tb\"/>", 1],
            'a raw LF in an attribute value' => ["<ph id=\"1\" dataRef=\"d1\" disp=\"a\nb\"/>", 1],
            'a hexadecimal reference to a TAB in an attribute value' => ['<ph id="1" dataRef="d1" disp="a&#x9;b"/>', 1],
            'a decimal reference to a TAB in an attribute value' => ['<ph id="1" dataRef="d1" disp="a&#9;b"/>', 1],
            'a reference to a control character in an attribute value' => ['<ph id="1" dataRef="d1" disp="a&#x1;b"/> <ph id="2" dataRef="d1"/>', 1],
            'a TAB before the bracket of a closing pc' => ["<pc id=\"1\" dataRefStart=\"d2\">t</pc\t>", 2],
            'references to a TAB, a LF and a CR in the text' => ['a&#9;b&#x0A;c&#xD; <ph id="1" dataRef="d1"/>', 1],
            'a reference to a control character in a comment' => ['a <!-- &#x1; --> <ph id="1" dataRef="d1"/>', 1],
        ];
    }

    /**
     * A segment that is not well-formed is returned as it is, without the control characters the file import and export remove
     */
    #[Test]
    public function a_segment_that_is_not_well_formed_is_returned_without_control_characters(): void
    {
        $string = "a\x01 <pc id=\"1\" dataRefStart=\"d2\">t\x7F <ph id=\"2\" dataRef=\"d1\"/>";

        $this->assertSame('a <pc id="1" dataRefStart="d2">t <ph id="2" dataRef="d1"/>', $this->getPcMapReplacer()->replace($string));
    }

    /**
     * When PCRE fails while replace() compares its markup with the one XmlParser read, the segment is returned as it is
     */
    #[Test]
    #[RunInSeparateProcess] // a pattern compiled earlier with JIT keeps it, whatever pcre.jit says now
    public function a_pcre_failure_in_the_markup_check_returns_the_segment_as_it_is(): void
    {
        $string = "a\t<!--" . str_repeat('x', 200) . '--> <ph id="1" dataRef="d1"/>';

        self::withBacktrackLimit(10, function () use ($string): void {
            $this->assertSame($string, $this->getPcMapReplacer()->replace($string));
        });
    }

    /**
     * The markup check itself reports the PCRE failure (replace() hides which step failed, since it returns the segment
     * on any failure)
     */
    #[Test]
    #[RunInSeparateProcess] // a pattern compiled earlier with JIT keeps it, whatever pcre.jit says now
    public function a_pcre_failure_in_the_markup_check_is_reported_by_that_step(): void
    {
        $string = "a\t<!--" . str_repeat('x', 200) . '--> <ph id="1" dataRef="d1"/>';

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('(comparing the markup with the one XmlParser read)');

        self::withBacktrackLimit(10, function () use ($string): void {
            (new ReflectionMethod(DataRefReplacer::class, 'readsLikeXmlParser'))->invoke(null, $string);
        });
    }

    /**
     * A PCRE failure while looking for the references XmlParser removes is reported by that step, not read as "no reference"
     */
    #[Test]
    #[RunInSeparateProcess] // a pattern compiled earlier with JIT keeps it, whatever pcre.jit says now
    public function a_pcre_failure_in_the_reference_scan_is_reported_by_that_step(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('(removing the characters XmlParser removes)');

        // a limit of 1 stops the reference scan only: the raw character step has no backtracking
        self::withBacktrackLimit(1, function (): void {
            (new ReflectionMethod(DataRefReplacer::class, 'xmlParserView'))->invoke(null, 'a&#x1;b');
        });
    }

    /**
     * restore() writes back a layer 2 tag next to markup that XmlParser reads differently ("<!\t--" is a comment for
     * XmlParser only), as on master: refusing the whole segment would leave the layer 2 tag in the target
     */
    #[Test]
    public function restore_writes_back_a_tag_next_to_markup_xml_parser_reads_differently(): void
    {
        $dataReplacer = $this->getPcMapReplacer();
        $tag = '<ph id="a" dataRef="d1"/>';

        $this->assertSame("<!\t-- x --> " . $tag, $dataReplacer->restore("<!\t-- x --> " . $dataReplacer->replace($tag)));
    }

    /**
     * A TAB in the text or in an attribute value does not change the markup: the tags are restored
     */
    #[Test]
    public function restore_writes_back_the_tags_next_to_a_tab(): void
    {
        $dataReplacer = $this->getPcMapReplacer();
        $string = "a\tb <ph id=\"1\" dataRef=\"d1\" disp=\"x\ty\"/> <pc id=\"2\" dataRefStart=\"d2\">t\t</pc>";
        $replaced = $dataReplacer->replace($string);

        $this->assertSame(3, substr_count($replaced, 'x-orig="'));
        $this->assertSame($string, $dataReplacer->restore($replaced));
    }

    /**
     * A long tag next to the layer 2 tags must not make restore() return them unchanged
     */
    #[Test]
    public function restore_is_not_stopped_by_a_tag_with_a_long_attribute_area(): void
    {
        $dataReplacer = $this->getPcMapReplacer();
        $string = 'Hi <pc id="1" dataRefStart="d2" dataRefEnd="d3">bold</pc> end';
        $longTag = ' <ph id="p"' . str_repeat(' ', 12000) . '/>';

        $this->assertSame($string . $longTag, $dataReplacer->restore($dataReplacer->replace($string) . $longTag));
    }

    /**
     * A PCRE failure must not be hidden: replace() keeps the segment as it is, restore() throws instead of handing back
     * layer 2 tags
     */
    #[Test]
    public function a_pcre_failure_is_not_hidden(): void
    {
        $dataReplacer = $this->getPcMapReplacer();
        $string = 'Hi <ph id="1" dataRef="d1"/> <pc id="2" dataRefStart="d2" dataRefEnd="d3">b</pc> end';
        $replaced = $dataReplacer->replace($string);

        self::withBacktrackLimit(1, function () use ($dataReplacer, $string, $replaced): void {
            $this->assertSame($string, $dataReplacer->replace($string));

            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Tag matching failed: Backtrack limit exhausted');
            $dataReplacer->restore($replaced);
        });
    }

    /**
     * A PCRE failure while checking x-orig must not leave the layer 2 <ph> in the target either
     */
    #[Test]
    public function a_pcre_failure_while_checking_x_orig_is_not_hidden(): void
    {
        $dataReplacer = $this->getPcMapReplacer();
        // 40 attributes: the outer scan needs a backtrack limit of about 10, the x-orig check about 130
        $attributes = implode('', array_map(static fn(int $i): string => ' a' . $i . '="x"', range(1, 40)));
        $replaced = $dataReplacer->replace('a <ph id="1" dataRef="d1"' . $attributes . '/> b');

        self::withBacktrackLimit(50, function () use ($dataReplacer, $replaced): void {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Tag matching failed: Backtrack limit exhausted');
            $dataReplacer->restore($replaced);
        });
    }

    /**
     * replace() never throws: a value of the wrong type in the map leaves the segment as it is, even when the tags
     * before it are already converted (never half converted)
     */
    #[Test]
    public function replace_returns_the_segment_when_the_map_holds_a_value_of_the_wrong_type(): void
    {
        $string = 'a <ph id="1" dataRef="d1"/> <ph id="2" dataRef="d2"/>';

        $this->assertSame($string, (new DataRefReplacer(['d1' => 'x', 'd2' => ['x']]))->replace($string)); // @phpstan-ignore argument.type
    }

    /**
     * XML allows spaces around the "=" of x-orig too
     */
    #[Test]
    public function an_x_orig_with_spaces_around_the_equal_sign_is_restored(): void
    {
        $dataReplacer = $this->getPcMapReplacer();
        $string = 'a <ph id="1" dataRef="d1"/> b';

        $this->assertSame($string, $dataReplacer->restore(str_replace('x-orig=', 'x-orig = ', $dataReplacer->replace($string))));
    }

    /**
     * A self-closed tag without a dataRef, or with a dataRef missing from the map, stays as it is next to a converted one
     */
    #[Test]
    #[DataProvider('selfClosedTagWithoutAMappedDataRefProvider')]
    public function a_self_closed_tag_without_a_mapped_data_ref_stays_raw(string $tag): void
    {
        $replaced = $this->getPcMapReplacer()->replace('a ' . $tag . ' <ph id="1" dataRef="d1"/>');

        $this->assertStringStartsWith('a ' . $tag . ' <ph id="1" ctype="' . CTypeEnum::PH_DATA_REF->value . '"', $replaced);
    }

    /**
     * @return array<string,array{string}>
     */
    public static function selfClosedTagWithoutAMappedDataRefProvider(): array
    {
        return [
            'no dataRef' => ['<ph id="2"/>'],
            'a dataRef missing from the map' => ['<ph id="3" dataRef="d9"/>'],
        ];
    }

    /**
     * Unlike a self-closed tag, a <pc> pair whose dataRef is missing from the map is converted, with "NULL" as its value
     */
    #[Test]
    public function a_pc_pair_with_a_data_ref_missing_from_the_map_takes_null(): void
    {
        $dataReplacer = $this->getPcMapReplacer();
        $string = '<pc id="4" dataRefStart="d9">x</pc>';

        $replaced = $dataReplacer->replace($string);

        $this->assertSame(2, substr_count($replaced, 'equiv-text="base64:' . base64_encode('NULL') . '"'), $replaced);
        $this->assertSame($string, $dataReplacer->restore($replaced));
    }

    /**
     * Only the tag a ctype was made from is restored from x-orig: anything else stays a layer 2 <ph>
     */
    #[Test]
    #[DataProvider('notTheOriginalTagProvider')]
    public function restore_keeps_a_layer_2_ph_whose_x_orig_is_not_the_tag_of_its_ctype(string $ctype, string $xOrig): void
    {
        $string = self::getLayer2Ph($ctype, $xOrig);

        $this->assertSame($string, $this->getPcMapReplacer()->restore($string));
    }

    /**
     * @return array<string,array{string,string}>
     */
    public static function notTheOriginalTagProvider(): array
    {
        $ph = CTypeEnum::PH_DATA_REF->value;

        return [
            'markup' => [$ph, base64_encode('<img src=x onerror=alert(1)>')],
            'text' => [$ph, base64_encode('plain text')],
            'two tags' => [$ph, base64_encode('<ph id="1"/><ph id="2"/>')],
            'a tag and text' => [$ph, base64_encode('<ph id="1"/>x')],
            'invalid base64' => [$ph, 'PHBoIGlkPSIxIi8+!!'],
            'invalid UTF-8' => [$ph, base64_encode("<ph id=\"\xff\"/>")],
            'invalid UTF-8 for a no-dataRef ph' => [CTypeEnum::ORIGINAL_PH_OR_NOT_DATA_REF->value, base64_encode("<ph id=\"\xff\"/>")],
            'a micro sign starting a name' => [$ph, base64_encode('<ph µ="x"/>')],
            'an ordinal indicator starting a name' => [$ph, base64_encode('<ph ª="x"/>')],
            'a superscript digit in a name' => [$ph, base64_encode('<ph a²="x"/>')],
            'an undeclared entity' => [$ph, base64_encode('<ph a="&foo;"/>')],
            'a non-ASCII undeclared entity' => [$ph, base64_encode('<ph a="&é;"/>')],
            'a reference to an illegal character' => [$ph, base64_encode('<ph a="&#0;"/>')],
            'a duplicate attribute' => [$ph, base64_encode('<ph a="1" a="2"/>')],
            'a raw control character' => [$ph, base64_encode("<ph a=\"\x01\"/>")],
            'a hex reference to a control character' => [$ph, base64_encode('<ph a="&#x1;"/>')],
            'a padded hex reference to a control character' => [$ph, base64_encode('<ph a="&#x001F;"/>')],
            'a NUL hex reference' => [$ph, base64_encode('<ph a="a&#x0;b"/>')],
            'a NUL hex reference after a long padded reference' => [$ph, base64_encode('<ph a="&#x' . str_repeat('0', 10000) . '9;&#x0;"/>')],
            'a tab in a name' => [$ph, base64_encode("<ph a\tb=\"x\"/>")],
            'a newline in a name' => [$ph, base64_encode("<ph a\nb=\"x\"/>")],
            'a DEL in a name' => [$ph, base64_encode("<ph a\x7Fb=\"x\"/>")],
            'a padded NUL hex reference' => [$ph, base64_encode('<ph a="a&#x00;b"/>')],
            'a closing pc with a no-break space' => [CTypeEnum::PC_CLOSE_DATA_REF->value, base64_encode("</pc\u{00A0}>")],
            'a closing pc with an ideographic space' => [CTypeEnum::ORIGINAL_PC_CLOSE_NO_DATA_REF->value, base64_encode("</pc\u{3000}>")],
            'an opening pc for a ph' => [$ph, base64_encode('<pc id="1" dataRefStart="d2">')],
            'a ph for a closing pc' => [CTypeEnum::PC_CLOSE_DATA_REF->value, base64_encode('<ph id="1"/>')],
            'a self-closed pc for an opening pc' => [CTypeEnum::PC_OPEN_DATA_REF->value, base64_encode('<pc id="1" dataRefStart="d2"/>')],
            'an upper case tag' => [$ph, base64_encode('<PH id="1" dataRef="d1"/>')],
            'markup in the attribute area' => [$ph, base64_encode('<ph <img src=x onerror=alert(1)/>')],
            'an unquoted value' => [$ph, base64_encode('<ph id=1/>')],
            'a "<" in a value' => [$ph, base64_encode('<ph id="<b>"/>')],
            'a bare "&"' => [$ph, base64_encode('<ph id="a & b"/>')],
            'no space between attributes' => [$ph, base64_encode('<ph id="1"dataRef="d1"/>')],
            'markup for a no-dataRef ph' => [CTypeEnum::ORIGINAL_PH_OR_NOT_DATA_REF->value, base64_encode('<img src=x onerror=alert(1)>')],
            'a ph for a no-dataRef opening pc' => [CTypeEnum::ORIGINAL_PC_OPEN_NO_DATA_REF->value, base64_encode('<ph id="1"/>')],
            'an opening pc for a no-dataRef closing pc' => [CTypeEnum::ORIGINAL_PC_CLOSE_NO_DATA_REF->value, base64_encode('<pc id="1">')],
            'a ctype without an original tag' => [CTypeEnum::ORIGINAL_X->value, base64_encode('<ph id="1"/>')],
        ];
    }

    /**
     * Any spelling the XML parser reads is written back: extra spaces, single quotes, references, a ">" in a value
     */
    #[Test]
    #[DataProvider('originalTagProvider')]
    public function restore_writes_back_the_original_tag_of_each_ctype(string $originalTag, string $ctype): void
    {
        $this->assertSame(
            'a ' . $originalTag . ' b',
            $this->getPcMapReplacer()->restore(self::getLayer2Ph($ctype, base64_encode($originalTag)))
        );
    }

    /**
     * @return array<string,array{string,string}>
     */
    public static function originalTagProvider(): array
    {
        return [
            'ph with extra spaces' => ['<ph  id="1"   dataRef = "d1" />', CTypeEnum::PH_DATA_REF->value],
            'sc with single quotes' => ["<sc id='1' dataRef='d1'/>", CTypeEnum::SC_DATA_REF->value],
            'ec' => ['<ec id="1" dataRef="d1"/>', CTypeEnum::EC_DATA_REF->value],
            'self-closed pc' => ['<pc id="1" dataRefStart="d1"/>', CTypeEnum::PC_SELF_CLOSE_DATA_REF->value],
            'opening pc' => ['<pc id="1" dataRefStart="d2">', CTypeEnum::PC_OPEN_DATA_REF->value],
            'closing pc' => ['</pc>', CTypeEnum::PC_CLOSE_DATA_REF->value],
            'closing pc with a space' => ['</pc >', CTypeEnum::PC_CLOSE_DATA_REF->value],
            'padded legal hex references' => ['<ph id="1" disp="&#x0A;&#x0009;&#x00e9;&#x20;"/>', CTypeEnum::PH_DATA_REF->value],
            'tab, LF and CR references' => ['<ph id="1" disp="a&#x9;&#xA;&#xD;b"/>', CTypeEnum::PH_DATA_REF->value],
            'references and a ">" in the values' => ['<ph id="1" disp=\'&lt;b&gt; &amp; &#xED; &#237;\' equiv="a>b"/>', CTypeEnum::PH_DATA_REF->value],
            'no-dataRef ph' => ['<ph id="1" disp="x"/>', CTypeEnum::ORIGINAL_PH_OR_NOT_DATA_REF->value],
            'no-dataRef opening pc' => ['<pc id="1" dispStart="[b]">', CTypeEnum::ORIGINAL_PC_OPEN_NO_DATA_REF->value],
            'no-dataRef self-closed pc' => ['<pc id="1" dispStart="[b]"/>', CTypeEnum::ORIGINAL_PC_OPEN_NO_DATA_REF->value],
            'no-dataRef closing pc' => ['</pc>', CTypeEnum::ORIGINAL_PC_CLOSE_NO_DATA_REF->value],
            'a newline between attributes' => ["<ph id=\"1\"\ndataRef=\"d1\"/>", CTypeEnum::PH_DATA_REF->value],
            'a tab between attributes' => ["<ph id=\"1\"\tdataRef=\"d1\"/>", CTypeEnum::PH_DATA_REF->value],
            'a carriage return between attributes' => ["<ph id=\"1\"\rdataRef=\"d1\"/>", CTypeEnum::PH_DATA_REF->value],
        ];
    }

    /**
     * A layer 2 <ph> already written in the source is not decoded into its x-orig on the way back
     */
    #[Test]
    public function a_layer_2_ph_in_the_source_survives_the_round_trip(): void
    {
        $dataReplacer = $this->getPcMapReplacer();
        $string = 'x <ph ctype="' . CTypeEnum::PH_DATA_REF->value . '" x-orig="PGI+"/> y';

        $this->assertSame($string, $dataReplacer->restore($dataReplacer->replace($string)));
    }

    /**
     * XML names are case-sensitive: <PC> is not a <pc>, as it is not for the self-closed tags
     */
    #[Test]
    public function an_upper_case_pc_is_not_replaced(): void
    {
        $string = '<PC id="1" dataRefStart="d2" dataRefEnd="d3">x</PC> <PC id="2" dataRefStart="d2"/>';

        $this->assertSame($string, $this->getPcMapReplacer()->replace($string));
    }

    /**
     * XML allows spaces around the "=" of an attribute
     */
    #[Test]
    public function a_data_ref_with_spaces_around_the_equal_sign_is_replaced(): void
    {
        $this->assertSame(
            'a <ph id="1" ctype="' . CTypeEnum::PH_DATA_REF->value . '" equiv-text="base64:' . base64_encode('&lt;br/&gt;') . '" x-orig="'
            . base64_encode('<ph id="1" dataRef = "d1"/>') . '"/> b',
            $this->getPcMapReplacer()->replace('a <ph id="1" dataRef = "d1"/> b')
        );
    }
}
