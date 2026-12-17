<?php

namespace Matecat\SubFiltering\Filters;

use Exception;
use Matecat\SubFiltering\Commons\AbstractHandler;
use Matecat\SubFiltering\Enum\CTypeEnum;
use Matecat\SubFiltering\Utils\DataRefReplacer;

class DataRefRestore extends AbstractHandler
{

    /**
     * @var array<string,string>
     */
    private array $dataRefMap = [];

    // x-orig is present only when equiv-text holds the disp/equiv value instead of the original tag
    private const string REGEXP = '|<ph[^>]+? ctype="%s" equiv-text="base64:([^"]*)"(?: x-orig="([^"]*)")?/>|iu';

    /**
     * @inheritDoc
     * @throws Exception
     */
    public function transform(string $segment): string
    {
        if (empty($this->dataRefMap)) {
            $this->dataRefMap = $this->pipeline->getDataRefMap();
        }

        if (empty($this->dataRefMap)) {
            $segment = $this->restoreXliffPhTagsFromMatecatPhTags($segment);

            return $this->restoreXliffPcTagsFromMatecatPhTags($segment);
        }

        $dataRefReplacer = new DataRefReplacer($this->dataRefMap);
        $segment = $dataRefReplacer->restore($segment);
        $segment = $this->restoreXliffPhTagsFromMatecatPhTags($segment);

        return $this->restoreXliffPcTagsFromMatecatPhTags($segment);
    }

    /**
     * This function restores <ph> tags (encoded as Matecat ph tags) without any dataRef correspondence
     * for the persistence layer (layer 0).
     *
     * Example:
     *
     * Saame nähtavuse piirangutega kontrollida, kes sisu näeb .<ph id="mtc_ph_u_1" equiv-text="base64:Jmx0O3BoIGlkPSJzb3VyY2UxIiBkYXRhUmVmPSJzb3VyY2UxIi8mZ3Q7"/>
     *
     * is transformed to:
     *
     * Saame nähtavuse piirangutega kontrollida, kes sisu näeb .<ph id="source1" dataRef="source1"/>
     *
     * @param string $segment
     *
     * @return string
     */
    private function restoreXliffPhTagsFromMatecatPhTags(string $segment): string
    {
        return $this->restoreOriginalTags($segment, CTypeEnum::ORIGINAL_PH_OR_NOT_DATA_REF);
    }

    /**
     * This function restores <pc> tags (encoded as Matecat ph tags) without any dataRef correspondence
     * for the persistence layer (layer 0).
     *
     * Example:
     *
     * Testo <ph id="source1_1" dataType="pcStart" originalData="Jmx0O3BjIGlkPSJzb3VyY2UxIiBkYXRhUmVmU3RhcnQ9InNvdXJjZTEiIGRhdGFSZWZFbmQ9InNvdXJjZTEiJmd0Ow==" dataRef="source1" equiv-text="base64:Xw=="/><ph id="mtc_u_1" equiv-text="base64:Jmx0O3BjIGlkPSIxdSIgdHlwZT0iZm10IiBzdWJUeXBlPSJtOnUiJmd0Ow=="/><ph id="mtc_u_2" equiv-text="base64:Jmx0Oy9wYyZndDs="/><ph id="source1_2" dataType="pcEnd" originalData="Jmx0Oy9wYyZndDs=" dataRef="source1" equiv-text="base64:Xw=="/>
     *
     * it is transformed to:
     *
     * Testo <pc id="source1" dataRefStart="source1" dataRefEnd="source1"><pc id="1u" type="fmt" subType="m:u"></pc></pc>
     *
     * @param string $segment
     *
     * @return string
     */
    private function restoreXliffPcTagsFromMatecatPhTags(string $segment): string
    {
        $segment = $this->restoreOriginalTags($segment, CTypeEnum::ORIGINAL_PC_OPEN_NO_DATA_REF);

        return $this->restoreOriginalTags($segment, CTypeEnum::ORIGINAL_PC_CLOSE_NO_DATA_REF);
    }

    /**
     * Writes back the original tag of each Matecat <ph> of the given ctype: x-orig, or equiv-text when there is no x-orig
     * (with a dataRef map, only the <ph> without an x-orig: see below).
     * Only the tag the ctype is made from is written (see DataRefReplacer::isOriginalTag()): anything else is not an
     * XLIFF tag this filter wrote, so the <ph> stays as it is.
     *
     * @param string $segment
     * @param CTypeEnum $ctype
     *
     * @return string
     */
    private function restoreOriginalTags(string $segment, CTypeEnum $ctype): string
    {
        preg_match_all(sprintf(self::REGEXP, $ctype->value), $segment, $matches);

        foreach ($matches[0] as $index => $match) {
            // with a map, DataRefReplacer::restore() has already written back every tag with an x-orig: one left here
            // is a tag it refused, or a source tag it has just given back, which must not be decoded a second time
            if (!empty($matches[2][$index]) && !empty($this->dataRefMap)) {
                continue;
            }

            $originalTag = DataRefReplacer::decodeOriginalTag($ctype->value, !empty($matches[2][$index]) ? $matches[2][$index] : $matches[1][$index]);

            if ($originalTag !== null) {
                $segment = str_replace($match, $originalTag, $segment);
            }
        }

        return $segment;
    }
}
