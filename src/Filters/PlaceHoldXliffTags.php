<?php
/**
 * Created by PhpStorm.
 * @author domenico domenico@translated.net / ostico@gmail.com
 * Date: 05/11/18
 * Time: 16.17
 *
 */

namespace Matecat\SubFiltering\Filters;

use Matecat\SubFiltering\Commons\AbstractHandler;
use Matecat\SubFiltering\Enum\ConstantEnum;
use Matecat\SubFiltering\Utils\TagRegex;

class PlaceHoldXliffTags extends AbstractHandler
{
    /**
     * @param string $segment
     * @return string
     */
    public function transform(string $segment): string
    {
        // input : <g id="43">bang &amp; &lt; 3 olufsen </g>; <x id="33"/>

        //remove not existent </x> tags
        $segment = preg_replace('|(</x>)|si', "", $segment) ?? $segment;

        $segment = $this->applyPlaceholders($segment);

        // "s": a newline is valid inside a tag (between attributes or in a value), and it must be encoded with the rest
        return preg_replace_callback(
            '/' . ConstantEnum::LTPLACEHOLDER->value . '(.*?)' . ConstantEnum::GTPLACEHOLDER->value . '/s',
            function ($matches) {
                return ConstantEnum::LTPLACEHOLDER->value . base64_encode(
                        $matches[1]
                    ) . ConstantEnum::GTPLACEHOLDER->value;
            },
            $segment
        ) ?? $segment; //base64 of the tag content to avoid unwanted manipulation
    }

    /**
     * @param string $segment
     * @return string
     */
    private function applyPlaceholders(string $segment): string
    {
        $patterns = [
            '#<(g\s*' . TagRegex::ATTRIBUTES . ')>#si',
            '#<(/g)>#si',
            '#<(x ' . TagRegex::ATTRIBUTES . ')>#si',
            '#<(bx(?:\s' . TagRegex::ATTRIBUTES . ')?/?)>#si',
            '#<(ex(?:\s' . TagRegex::ATTRIBUTES . ')?/?)>#si',
            '#<(bpt\s*' . TagRegex::ATTRIBUTES . ')>#si',
            '#<(/bpt)>#si',
            '#<(ept\s*' . TagRegex::ATTRIBUTES . ')>#si',
            '#<(/ept)>#si',
            '#<(ph ' . TagRegex::ATTRIBUTES . ')>#si',
            '#<(/ph)>#si',
            '#<(ec ' . TagRegex::ATTRIBUTES . ')>#si',
            '#<(/ec)>#si',
            '#<(sc ' . TagRegex::ATTRIBUTES . ')>#si',
            '#<(/sc)>#si',
            '#<(pc ' . TagRegex::ATTRIBUTES . ')>#si',
            '#<(/pc)>#si',
            '#<(it ' . TagRegex::ATTRIBUTES . ')>#si',
            '#<(/it)>#si',
            '#<(mrk\s*' . TagRegex::ATTRIBUTES . ')>#si',
            '#<(/mrk)>#si',
        ];
        foreach ($patterns as $pattern) {
            $segment = preg_replace(
                $pattern,
                ConstantEnum::LTPLACEHOLDER->value . "$1" . ConstantEnum::GTPLACEHOLDER->value,
                $segment
            ) ?? $segment;
        }

        return $segment;
    }

}
