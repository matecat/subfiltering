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
use Matecat\SubFiltering\Utils\DataRefReplacer;

class MateCatCustomPHToOriginalValue extends AbstractHandler
{

    /**
     * @param string $segment
     * @return string
     */
    public function transform(string $segment): string
    {
        $segment = $this->restoreOriginalTags($segment);

        return $this->restoreFilteredContent($segment);
    }

    /**
     * This pipeline method is needed to restore x-original content (when an entire tag is replaced with a PH)
     *
     * @param string $segment
     *
     * @return string
     */
    private function restoreOriginalTags(string $segment): string
    {
        preg_match_all(
            '|<ph id\s*=\s*["\']mtc_\d+["\'] ctype\s*=\s*["\']([^"\']+)["\'] x-orig\s*=\s*["\']([^"\']+)["\'] equiv-text\s*=\s*["\']base64:[^"\']+["\']\s*/>|iU',
            $segment,
            $html,
            PREG_SET_ORDER
        ); // Ungreedy
        foreach ($html as $subfilter_tag) {
            $value = $this->decode($subfilter_tag[1], $subfilter_tag[2]);

            if ($value !== null) {
                $segment = str_replace($subfilter_tag[0], $value, $segment);
            }
        }

        return $segment;
    }

    /**
     * This pipeline method is needed to restore a filtered block (as PH tag) to its original value.
     * It can be everything filtered out: sprintf, html, etc.
     *
     * @param string $segment
     *
     * @return string
     */
    private function restoreFilteredContent(string $segment): string
    {
        // pipeline for restore PH tag of subfiltering to original encoded HTML
        preg_match_all(
            '|<ph id\s*=\s*["\']mtc_\d+["\'] ctype\s*=\s*["\']([\w\-]+)["\'] equiv-text\s*=\s*["\']base64:([^"\']+)["\']\s*/>|iU',
            $segment,
            $html,
            PREG_SET_ORDER
        ); // Ungreedy

        foreach ($html as $subfilter_tag) {
            /*
             * This code tries to handle xliff/html tags (encoded) inside an xliff.
             */
            $value = $this->decode($subfilter_tag[1], $subfilter_tag[2]);

            if ($value !== null) {
                $segment = str_replace($subfilter_tag[0], $value, $segment);
            }
        }

        return $segment;
    }

    /**
     * A filtered block can hold anything, but a dataRef ctype (x-ph_data_ref, x-original_pc_open, ...) is made from one
     * XLIFF tag only: any other value is not what the DataRef filters wrote, so the <ph> stays as it is.
     * The ctype is matched case-insensitively above, so it is lowered here, or an upper case ctype would skip the check.
     *
     * @param string $ctype
     * @param string $base64
     *
     * @return string|null the decoded value, or null when the <ph> must stay as it is
     */
    private function decode(string $ctype, string $base64): ?string
    {
        $ctype = strtolower($ctype);

        return CTypeEnum::isLayer2Constant($ctype) ? DataRefReplacer::decodeOriginalTag($ctype, $base64) : base64_decode($base64);
    }

}