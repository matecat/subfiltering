<?php
/**
 * Created by PhpStorm.
 * @author hashashiyyin domenico@translated.net / ostico@gmail.com
 * Date: 22/04/24
 * Time: 15:13
 *
 */

namespace Matecat\SubFiltering\Utils;

use DOMException;
use Exception;
use Matecat\SubFiltering\Enum\CTypeEnum;
use Matecat\XmlParser\Exception\InvalidXmlException;
use Matecat\XmlParser\Exception\XmlParsingException;
use Matecat\XmlParser\XmlParser;
use RuntimeException;
use Throwable;

/**
 * Tags are always located on the raw string (regular expressions with byte offsets) and only the matched tag is parsed
 * to read its attributes. Never search the string for a tag re-serialized by the XML parser: libxml writes it back
 * with double quotes, single spaces and every non-ASCII character of an attribute as a character reference
 * (disp="Condomínio" becomes disp="Condom&#xED;nio"), so it does not match the original tag and is left unconverted.
 */
class DataRefReplacer
{
    /**
     * The attributes of a tag. A slash or a ">" is allowed only inside quoted attribute values (ex. dispEnd="[/b]").
     *
     * Every loop is possessive: PCRE keeps no backtrack point per character, so a tag with a very long attribute area
     * does not exhaust the JIT stack. The three branches start with different characters, so the matches stay the same.
     */
    private const string ATTRIBUTES_REGEX = '(?:\\s(?:[^>/"\']++|"[^"]*+"|\'[^\']*+\')*+)?';

    /**
     * A comment, a CDATA section or a processing instruction: matched first and left as it is, since a tag written in it is text.
     * Each one is a possessive loop that stops at its closing marker (a lazy ".*?" exhausts the backtrack limit on a long comment).
     */
    private const string NOT_MARKUP_REGEX = '<!--(?:[^-]++|-(?!->))*+-->|<!\\[CDATA\\[(?:[^\\]]++|\\](?!\\]>))*+\\]\\]>|<\\?(?:[^?]++|\\?(?!>))*+\\?>';

    /**
     * A self-closed tag (group 1 is its name; it is not set for the text matched by NOT_MARKUP_REGEX).
     */
    private const string SELF_CLOSED_TAG_REGEX = '#' . self::NOT_MARKUP_REGEX . '|<(ph|sc|ec|pc)' . self::ATTRIBUTES_REGEX . '/>#su';

    /**
     * An opening (not self-closed) <pc> tag or a closing </pc> tag, in document order (or the text matched by NOT_MARKUP_REGEX).
     */
    private const string PC_PAIR_TOKEN_REGEX = '#' . self::NOT_MARKUP_REGEX . '|<pc' . self::ATTRIBUTES_REGEX . '>|' . self::PC_CLOSING_TAG_REGEX . '#su';

    /**
     * A closing </pc> tag.
     */
    private const string PC_CLOSING_TAG_REGEX = '</pc\\s*>';

    /**
     * @var Map
     */
    private Map $map;

    /**
     * @var bool
     */
    private bool $useDisplayValues;

    /**
     * DataRefReplacer constructor.
     *
     * @param array<string,string> $map
     * @param bool $useDisplayValues when false, equiv-text always holds the dataRef value and disp/equiv attributes are ignored
     *                               (the output is the same as before v4.2.0, needed to compare source and target tags or to hash segments)
     */
    public function __construct(array $map = [], bool $useDisplayValues = true)
    {
        $this->map = Map::instance($this->sanitizeMap($map));
        $this->useDisplayValues = $useDisplayValues;
    }

    /**
     * This function inserts a new attribute called 'equiv-text' from dataRef contained in <ph>, <sc>, <ec>, <pc> tags against the provided map array
     *
     * For a complete reference see:
     *
     * Http://docs.oasis-open.org/xliff/xliff-core/v2.1/os/xliff-core-v2.1-os.html#dataref
     *
     * @param string $string
     *
     * @return string
     */
    public function replace(string $string): string
    {
        // if the map is empty
        // or the string has not a dataRef attribute
        // return string as is
        if ($this->map->isEmpty() || !$this->hasAnyDataRefAttribute($string)) {
            return $string;
        }

        // a malformed segment (ex. an opening tag and no closing) is returned as it is
        try {
            XmlParser::parse($string, true);

            // self-closed <ph>|<sc>|<ec>|<pc> tags first, then the <pc> ... </pc> pairs
            return $this->replacePcTagPairs($this->replaceSelfClosedTags($string));
        } catch (Throwable) {
            // if something fails here, do not throw an exception and return the original string, never a half-converted one
            return $string;
        }
    }

    /**
     * Returns the value to show for an inline code (XLIFF 2.0), following the priority disp -> equiv.
     * Returns null when neither attribute is set (or both are empty), so the caller can fall back to the dataRef value.
     *
     * The value is encoded like the <originalData> values of the dataRef map (see matecat/xliff-parser).
     *
     * @see http://docs.oasis-open.org/xliff/xliff-core/v2.1/os/xliff-core-v2.1-os.html#disp
     *
     * @param array<string,string> $attributes the (XmlParser decoded) attributes of the tag
     * @param string $dispAttribute disp|dispStart|dispEnd
     * @param string $equivAttribute equiv|equivStart|equivEnd
     *
     * @return string|null
     */
    public static function getDisplayValue(array $attributes, string $dispAttribute, string $equivAttribute): ?string
    {
        foreach ([$dispAttribute, $equivAttribute] as $attribute) {
            if (isset($attributes[$attribute]) && $attributes[$attribute] !== '') {
                return self::encodeDisplayValue($attributes[$attribute]);
            }
        }

        return null;
    }

    /**
     * @param array<string,string> $attributes
     * @param string $dispAttribute
     * @param string $equivAttribute
     *
     * @return string|null null when display values are disabled
     */
    private function getDisplayValueIfEnabled(array $attributes, string $dispAttribute, string $equivAttribute): ?string
    {
        return $this->useDisplayValues ? self::getDisplayValue($attributes, $dispAttribute, $equivAttribute) : null;
    }

    /**
     * XmlParser decodes attribute values, so re-encode them the same way xliff-parser encodes <originalData>:
     * double escaped entities are decoded once, then the special chars are escaped (quotes excluded).
     *
     * The value is always escaped, the existing entities excluded: a disp holding a double escaped entity
     * next to markup (disp="&lt;img src=x onerror=…&gt; &amp;amp;lt;") must not reach the editor as live markup.
     *
     * @param string $value
     *
     * @return string
     */
    private static function encodeDisplayValue(string $value): string
    {
        $value = preg_replace('/&amp;([#a-zA-Z0-9]{1,20};)/u', '&$1', $value) ?? $value;

        // The HTML 4.01 table does not know &apos;, so it is kept aside: the HTML5 table would stop escaping a
        // literal &angle; and the label would show ∠
        return implode('&apos;', array_map(
            static fn (string $part): string => htmlspecialchars($part, ENT_NOQUOTES, 'UTF-8', false),
            explode('&apos;', $value)
        ));
    }

    /**
     * @param string $string
     *
     * @return bool
     */
    private function hasAnyDataRefAttribute(string $string): bool
    {
        // XML allows spaces around "="
        return (bool)preg_match('/\bdataRef(?:Start|End)?\s*=\s*[\'"]/', $string);
    }

    /**
     * Check if values in the map are null or an empty string, in that case, convert them to NULL string
     *
     * @param array<string,?string> $map
     *
     * @return array<string,?string>
     */
    private function sanitizeMap(array $map): array
    {
        foreach ($map as $name => $value) {
            if (is_null($value) || $value === '') {
                $map[$name] = 'NULL';
            }
        }

        return $map;
    }

    /**
     * Replace self-closed <ph>, <sc>, <ec> (dataRef) and <pc> (dataRefStart) tags with a Matecat <ph> tag.
     *
     * <ec> and <sc> tags are converted to <ph> tags (needed by Matecat). If there is no id attribute, the dataRef value is used.
     * preg_replace_callback() takes the returned tag literally, so "$50" or "\1" in an attribute is not a backreference.
     *
     * @param string $string
     *
     * @return string
     */
    private function replaceSelfClosedTags(string $string): string
    {
        return self::failOnPcreError(preg_replace_callback(
            self::SELF_CLOSED_TAG_REGEX,
            fn(array $match): string => isset($match[1]) ? $this->getNewSelfClosedTagString($match[0], $match[1]) ?? $match[0] : $match[0],
            $string
        ));
    }

    /**
     * preg_replace_callback() returns null when PCRE fails (ex. a backtrack or JIT stack limit): never hide it by
     * returning the input, or restore() hands back a string with Matecat layer 2 tags still in it.
     *
     * @param string|null $result
     *
     * @return string
     * @throws RuntimeException
     */
    private static function failOnPcreError(?string $result): string
    {
        if ($result === null) {
            throw self::pcreFailure();
        }

        return $result;
    }

    private static function pcreFailure(): RuntimeException
    {
        return new RuntimeException('Tag matching failed: ' . preg_last_error_msg());
    }

    /**
     * @param string $rawTag the self-closed tag as it is in the string
     * @param string $tagName
     *
     * @return string|null null when the tag has no correspondence in the map
     * @throws DOMException
     * @throws InvalidXmlException
     * @throws XmlParsingException
     */
    private function getNewSelfClosedTagString(string $rawTag, string $tagName): ?string
    {
        // a tag without a dataRef cannot be replaced: do not parse it
        if (!str_contains($rawTag, 'dataRef')) {
            return null;
        }

        $attributes = self::getTagAttributes($rawTag);

        if ($tagName === 'pc') {
            $dataRefValue = isset($attributes['dataRefStart']) ? $this->map->get($attributes['dataRefStart']) : null;
            [$id, $dispAttribute, $equivAttribute, $ctype, $upCountIdValue] = [
                $attributes['id'] ?? null, 'dispStart', 'equivStart', CTypeEnum::PC_SELF_CLOSE_DATA_REF->value, '_1'
            ];
        } else {
            $dataRefName = $attributes['dataRef'] ?? null;
            $dataRefValue = $dataRefName ? $this->map->get($dataRefName) : null;
            $ctype = match ($tagName) {
                'sc' => CTypeEnum::SC_DATA_REF->value,
                'ec' => CTypeEnum::EC_DATA_REF->value,
                default => CTypeEnum::PH_DATA_REF->value,
            };
            [$id, $dispAttribute, $equivAttribute, $upCountIdValue] = [$attributes['id'] ?? $dataRefName, 'disp', 'equiv', null];
        }

        if (!$dataRefValue) {
            return null;
        }

        return $this->getNewTagString(
            $rawTag,
            $id,
            $this->getDisplayValueIfEnabled($attributes, $dispAttribute, $equivAttribute) ?? $dataRefValue,
            $ctype,
            $upCountIdValue
        );
    }

    /**
     * Replace the opening <pc> tags with a dataRefStart (or only a dataRefEnd) and their closing </pc> tags.
     *
     * Each </pc> is paired with its opening <pc> through a stack, so an empty pair (<pc id="1" dataRefStart="d1"></pc>)
     * and nested pairs are handled the same way. The closing tag takes dataRefEnd, falling back to dataRefStart.
     *
     * @param string $string
     *
     * @return string
     */
    private function replacePcTagPairs(string $string): string
    {
        $openingStack = [];

        return self::failOnPcreError(preg_replace_callback(
            self::PC_PAIR_TOKEN_REGEX,
            function (array $match) use (&$openingStack): string {
                $rawTag = $match[0];

                if (str_starts_with($rawTag, '<!') || str_starts_with($rawTag, '<?')) {
                    return $rawTag;
                }

                if (str_starts_with($rawTag, '</')) {
                    $opening = array_pop($openingStack);

                    if (!isset($opening['dataRefEnd'])) {
                        return $rawTag;
                    }

                    return $this->getNewTagString(
                        $rawTag,
                        $opening['id'],
                        $opening['displayValue'] ?? $this->map->getOrDefault($opening['dataRefEnd'], 'NULL'),
                        CTypeEnum::PC_CLOSE_DATA_REF->value,
                        '_2'
                    );
                }

                $attributes = self::getTagAttributes($rawTag);
                $dataRefStart = $attributes['dataRefStart'] ?? $attributes['dataRefEnd'] ?? null;

                $openingStack[] = [
                    'id' => $attributes['id'] ?? null,
                    'dataRefEnd' => $attributes['dataRefEnd'] ?? $dataRefStart,
                    'displayValue' => $this->getDisplayValueIfEnabled($attributes, 'dispEnd', 'equivEnd'),
                ];

                if ($dataRefStart === null) {
                    return $rawTag;
                }

                return $this->getNewTagString(
                    $rawTag,
                    $attributes['id'] ?? null,
                    $this->getDisplayValueIfEnabled($attributes, 'dispStart', 'equivStart') ?? $this->map->getOrDefault($dataRefStart, 'NULL'),
                    CTypeEnum::PC_OPEN_DATA_REF->value,
                    '_1'
                );
            },
            $string
        ));
    }

    /**
     * @param string $string
     *
     * @return string
     * @throws DOMException
     * @throws InvalidXmlException
     * @throws XmlParsingException
     * @throws RuntimeException
     */
    public function restore(string $string): string
    {
        // if the map is empty return string as is
        if ($this->map->isEmpty()) {
            return $string;
        }

        // a malformed segment throws, as it always did
        XmlParser::parse($string, true);

        // the original tag is taken literally: "$50", "${1}" or "\1" in one of its attributes must survive
        return self::failOnPcreError(preg_replace_callback(
            self::SELF_CLOSED_TAG_REGEX,
            static function (array $match): string {
                // only a Matecat layer 2 <ph> carries the original tag in x-orig: do not parse the others
                if (($match[1] ?? null) !== 'ph' || !str_contains($match[0], 'x-orig')) {
                    return $match[0];
                }

                $attributes = self::getTagAttributes($match[0]);
                $originalTagRegex = self::getOriginalTagRegex($attributes['ctype'] ?? '');

                if (empty($attributes['x-orig']) || $originalTagRegex === null) {
                    return $match[0];
                }

                $original = base64_decode($attributes['x-orig'], true);

                // invalid base64 or UTF-8 is not a tag: keep the layer 2 <ph> (the /u check below would fail on it as a PCRE error)
                if ($original === false || preg_match('//u', $original) !== 1) {
                    return $match[0];
                }

                // x-orig must hold exactly the tag its ctype was made from: anything else is not written to the target
                $isOriginalTag = preg_match($originalTagRegex, $original);

                if ($isOriginalTag === false) {
                    throw self::pcreFailure();
                }

                return $isOriginalTag === 1 && self::isWellFormedTag($original) ? $original : $match[0];
            },
            $string
        ));
    }

    /**
     * The shape of the only tag a layer 2 ctype can be made from, so x-orig cannot write anything else to the target:
     * replace() writes the *_data_ref ctypes, the DataRefReplace filter the x-original_* ones. Null for any other ctype.
     * The shape is not enough (ATTRIBUTES_REGEX accepts an unquoted "<" or "&"): see isWellFormedTag().
     *
     * @param string $ctype
     *
     * @return string|null
     */
    private static function getOriginalTagRegex(string $ctype): ?string
    {
        $attributes = self::ATTRIBUTES_REGEX;

        $tag = match (CTypeEnum::tryFrom($ctype)) {
            CTypeEnum::PH_DATA_REF, CTypeEnum::ORIGINAL_PH_OR_NOT_DATA_REF => '<ph' . $attributes . '/>',
            CTypeEnum::SC_DATA_REF => '<sc' . $attributes . '/>',
            CTypeEnum::EC_DATA_REF => '<ec' . $attributes . '/>',
            CTypeEnum::PC_SELF_CLOSE_DATA_REF => '<pc' . $attributes . '/>',
            CTypeEnum::PC_OPEN_DATA_REF => '<pc' . $attributes . '>',
            CTypeEnum::ORIGINAL_PC_OPEN_NO_DATA_REF => '<pc' . $attributes . '/?>',
            CTypeEnum::PC_CLOSE_DATA_REF, CTypeEnum::ORIGINAL_PC_CLOSE_NO_DATA_REF => self::PC_CLOSING_TAG_REGEX,
            default => null,
        };

        return $tag === null ? null : '#^' . $tag . '\\z#su';
    }

    /**
     * Whether the XML parser reads the tag (attribute names, quotes, entities, characters, duplicate attributes): the same
     * rules the segment itself passed in replace(), so a tag written back by restore() keeps the target well-formed.
     * A closing tag is parsed after an opening one (its regex alone takes any Unicode space before ">").
     * XmlParser hides the C0 control characters from libxml (raw or as a hex reference), so they are refused here.
     *
     * @param string $tag
     *
     * @return bool
     */
    private static function isWellFormedTag(string $tag): bool
    {
        // C0 controls other than tab, LF and CR are not XML characters. "0*" must not be possessive: in &#x0; the
        // leading zeros have to give one back to the group, or the NUL reference passes
        if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]|&#x0*(?:[0-8BbCcEeFf]|1[0-9A-Fa-f]);/', $tag) === 1) {
            return false;
        }

        try {
            if (str_starts_with($tag, '</')) {
                XmlParser::parse('<pc>' . $tag, true);
            } else {
                self::getTagAttributes($tag);
            }

            return true;
        } catch (Exception) {
            return false;
        }
    }

    /**
     * The decoded attributes of a single tag, as it is in the string: a self-closed tag or an opening tag
     * (its closing tag is added here, to not break XML integrity).
     *
     * @param string $tag
     *
     * @return array<string,string>
     * @throws DOMException
     * @throws InvalidXmlException
     * @throws XmlParsingException
     */
    public static function getTagAttributes(string $tag): array
    {
        $xml = str_ends_with($tag, '/>') ? $tag : $tag . '</' . (preg_match('/^<([^\s>\/]+)/', $tag, $tagName) ? $tagName[1] : '') . '>';

        return XmlParser::parse($xml, true)[0]->attributes ?? [];
    }

    /**
     * @param string $actualNodeString
     * @param string|null $id
     * @param string $dataRefValue
     * @param string $ctype
     * @param string|null $upCountIdValue
     *
     * @return string
     */
    private function getNewTagString(
        string $actualNodeString,
        ?string $id,
        string $dataRefValue,
        string $ctype,
        ?string $upCountIdValue = null
    ): string {
        $newTag = ['<ph'];

        if (isset($id)) {
            // the id is a decoded attribute value: escape it again, or a quote, an ampersand or a "<" in it breaks the tag
            $newTag[] = 'id="' . htmlspecialchars($id . $upCountIdValue, ENT_QUOTES | ENT_XML1, 'UTF-8') . '"';
        }

        $newTag[] = 'ctype="' . $ctype . '"';
        $newTag[] = 'equiv-text="base64:' . base64_encode($dataRefValue) . '"';
        $newTag[] = 'x-orig="' . base64_encode($actualNodeString) . '"';

        return implode(" ", $newTag) . '/>';
    }

}
