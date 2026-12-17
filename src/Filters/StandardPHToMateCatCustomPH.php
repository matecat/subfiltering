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

class StandardPHToMateCatCustomPH extends AbstractHandler
{
    public function transform(string $segment): string
    {
        $segment = $this->filterPhTagContent($segment);

        return $this->filterOriginalSelfClosePhTagsWithEquivText($segment);
    }

    /**
     * @param string $segment
     *
     * @return string
     */
    private function filterPhTagContent(string $segment): string
    {
        if (preg_match('|</ph>|s', $segment)) {
            preg_match_all('#<ph id=["\']([^\'"]+?)["\']' . TagRegex::ATTRIBUTES . '>(.*?)</ph>#', $segment, $phTags, PREG_SET_ORDER);
            foreach ($phTags as $group) {
                $segment = preg_replace(
                    '/' . preg_quote($group[0], '/') . '/',
                    '<ph id="' . $this->getPipeline()->getNextId(
                    ) . '" ctype="' . CTypeEnum::ORIGINAL_PH_CONTENT->value . '" x-orig="' . base64_encode(
                        $group[0]
                    ) . '" equiv-text="base64:' .
                    base64_encode(htmlentities($group[2], ENT_NOQUOTES | 16 /* ENT_XML1 */, 'UTF-8')) .
                    '"/>',
                    $segment,
                    1
                ) ?? $segment;
            }
        }

        return $segment;
    }

    /**
     * Show the equivalent text of the <ph> tag instead of the tag itself.
     *
     * @param string $segment
     *
     * @return string
     */
    private function filterOriginalSelfClosePhTagsWithEquivText(string $segment): string
    {
        preg_match_all('#<ph\s' . TagRegex::ATTRIBUTES . '>#', $segment, $phTags);

        foreach ($phTags[0] as $phTag) {
            $equivText = str_ends_with($phTag, '/>') ? TagRegex::getQuotedAttribute($phTag, 'equiv-text') : null;

            // a self-closed <ph> with an equiv-text, excluding the ones already encoded
            if ($equivText === null || str_starts_with($equivText, '"base64:') || str_starts_with($equivText, "'base64:")) {
                continue;
            }

            $equivText = substr($equivText, 1, -1);
            $segment = preg_replace(
                '/' . preg_quote($phTag, '/') . '/',
                '<ph id="' . $this->getPipeline()->getNextId(
                ) . '" ctype="' . CTypeEnum::ORIGINAL_SELF_CLOSE_PH_WITH_EQUIV_TEXT->value . '" x-orig="' . base64_encode(
                    $phTag
                ) . '" equiv-text="base64:' .
                base64_encode($equivText !== '' ? $equivText : 'NULL') .
                '"/>',
                $segment,
                1
            ) ?? $segment;
        }

        return $segment;
    }

}


