<?php
/**
 * Created by PhpStorm.
 * @author domenico domenico@translated.net / ostico@gmail.com
 * Date: 11/01/19
 * Time: 15.11
 *
 */

namespace Matecat\SubFiltering\Filters;

use Matecat\SubFiltering\Commons\AbstractHandler;
use Matecat\SubFiltering\Enum\CTypeEnum;
use Matecat\SubFiltering\Utils\TagRegex;

class StandardXEquivTextToMateCatCustomPH extends AbstractHandler
{

    /**
     * @param string $segment
     * @return string
     */
    public function transform(string $segment): string
    {
        preg_match_all('#<x\s' . TagRegex::ATTRIBUTES . '>#', $segment, $xTags);

        foreach ($xTags[0] as $xTag) {
            $equivText = str_ends_with($xTag, '/>') ? TagRegex::getQuotedAttribute($xTag, 'equiv-text') : null;

            // a self-closed <x> with a double quoted equiv-text
            if ($equivText === null || !str_starts_with($equivText, '"')) {
                continue;
            }

            $segment = preg_replace(
                '/' . preg_quote($xTag, '/') . '/',
                '<ph id="' . $this->getPipeline()->getNextId(
                ) . '" ctype="' . CTypeEnum::ORIGINAL_X->value . '" x-orig="' . base64_encode(
                    $xTag
                ) . '" equiv-text="base64:' . base64_encode(substr($equivText, 1, -1)) . '"/>',
                $segment,
                1
            ) ?? $segment;
        }

        return $segment;
    }


}


