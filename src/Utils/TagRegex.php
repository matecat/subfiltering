<?php

namespace Matecat\SubFiltering\Utils;

/**
 * Regex fragments for the attribute area of a tag. A ">" inside a quoted attribute value is valid XML, so it must not
 * end the tag: the area is matched one quoted value at a time, never with ".*?" or "[^>]*".
 */
final class TagRegex
{
    /**
     * A quoted attribute value, possessive
     */
    public const string QUOTED_VALUE = '"[^"]*+"|\'[^\']*+\'';

    /**
     * The attribute area, as long as it goes. Every loop is possessive and the branches start with different
     * characters, so a long attribute area neither backtracks nor exhausts the PCRE JIT stack.
     */
    public const string ATTRIBUTES = '(?:[^>"\']++|' . self::QUOTED_VALUE . ')*+';

    /**
     * The quoted value of an attribute of a tag matched with ATTRIBUTES, quotes included, or null when the tag has no
     * such attribute with a quoted value. The attributes are read in order, each with its whole value, so a name
     * written inside another value is not taken for an attribute (and no lazy loop runs over the attribute area).
     *
     * @param string $tag
     * @param string $name
     *
     * @return string|null
     */
    public static function getQuotedAttribute(string $tag, string $name): ?string
    {
        preg_match_all('#([^\s=>"\'/]++)\s*+=\s*+(' . self::QUOTED_VALUE . ')#', $tag, $attributes, PREG_SET_ORDER);

        foreach ($attributes as $attribute) {
            if ($attribute[1] === $name) {
                return $attribute[2];
            }
        }

        return null;
    }
}
