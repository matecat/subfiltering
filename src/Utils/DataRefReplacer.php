<?php
/**
 * Created by PhpStorm.
 * @author hashashiyyin domenico@translated.net / ostico@gmail.com
 * Date: 22/04/24
 * Time: 15:13
 *
 */

namespace Matecat\SubFiltering\Utils;

use DOMDocument;
use DOMException;
use Matecat\SubFiltering\Enum\CTypeEnum;
use Matecat\SubFiltering\Filters\RemoveDangerousChars;
use Matecat\XmlParser\AbstractParser;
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
    private const string ATTRIBUTES_REGEX = '(?:\\s(?:[^>/"\']++|' . TagRegex::QUOTED_VALUE . ')*+)?';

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
     * Everything the regexes of replace() read as markup: comments, CDATA sections, processing instructions and the tags
     * they convert or pair (see readsLikeXmlParser()).
     */
    private const string MARKUP_TOKEN_REGEX = '#' . self::NOT_MARKUP_REGEX . '|<(?:ph|sc|ec|pc)' . self::ATTRIBUTES_REGEX . '/?>|' . self::PC_CLOSING_TAG_REGEX . '#su';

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
        // (nor any layer 2 ctype: see getLayer2TagInTheSource())
        if ($this->map->isEmpty() || (!$this->hasAnyDataRefAttribute($string) && !self::hasAnyLayer2CType($string))) {
            return $string;
        }

        // the control characters the file import and export remove: XmlParser strips them before parsing, so the
        // regexes below must read the same string (a control character in "</pc\x01>" or "<!\x01--" would hide that markup)
        $string = RemoveDangerousChars::strip($string);

        // a malformed segment (ex. an opening tag and no closing) is returned as it is (without the control characters).
        // Each tag to convert is checked on its own with libxml (see isOriginalTag())
        try {
            XmlParser::parse($string, true);

            if (!self::readsLikeXmlParser($string)) {
                return $string;
            }

            // self-closed <ph>|<sc>|<ec>|<pc> tags first, then the <pc> ... </pc> pairs
            return $this->replacePcTagPairs($this->replaceSelfClosedTags($string));
        } catch (Throwable) {
            // if something fails here, do not throw an exception: return the whole string, never a half-converted one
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
        ), 'replacing the self-closed tags');
    }

    /**
     * preg_replace_callback() returns null when PCRE fails (ex. a backtrack or JIT stack limit): never hide it by
     * returning the input, or restore() hands back a string with Matecat layer 2 tags still in it.
     *
     * @param string|null $result
     * @param string $step what was running, for the exception message
     *
     * @return string
     * @throws RuntimeException
     */
    private static function failOnPcreError(?string $result, string $step): string
    {
        if ($result === null) {
            throw self::pcreFailure($step);
        }

        return $result;
    }

    /**
     * @param string $step what was running, so a log line tells the failing call apart
     */
    private static function pcreFailure(string $step): RuntimeException
    {
        return new RuntimeException('Tag matching failed: ' . preg_last_error_msg() . ' (' . $step . ')');
    }

    /**
     * @param string $rawTag the self-closed tag as it is in the string
     * @param string $tagName
     *
     * @return string|null null when the tag has no correspondence in the map, or restore() could not write it back
     * @throws DOMException
     * @throws InvalidXmlException
     * @throws XmlParsingException
     */
    private function getNewSelfClosedTagString(string $rawTag, string $tagName): ?string
    {
        $layer2Tag = $tagName === 'ph' ? $this->getLayer2TagInTheSource($rawTag) : null;

        if ($layer2Tag !== null) {
            return $layer2Tag;
        }

        $ctype = match ($tagName) {
            'pc' => CTypeEnum::PC_SELF_CLOSE_DATA_REF->value,
            'sc' => CTypeEnum::SC_DATA_REF->value,
            'ec' => CTypeEnum::EC_DATA_REF->value,
            default => CTypeEnum::PH_DATA_REF->value,
        };

        // a tag without a dataRef cannot be replaced, and a tag that restore() would refuse must not be
        if (!str_contains($rawTag, 'dataRef') || !self::isOriginalTag($ctype, $rawTag)) {
            return null;
        }

        $attributes = self::getTagAttributes($rawTag);

        if ($tagName === 'pc') {
            $dataRefValue = isset($attributes['dataRefStart']) ? $this->map->get($attributes['dataRefStart']) : null;
            [$id, $dispAttribute, $equivAttribute, $upCountIdValue] = [$attributes['id'] ?? null, 'dispStart', 'equivStart', '_1'];
        } else {
            $dataRefName = $attributes['dataRef'] ?? null;
            $dataRefValue = $dataRefName ? $this->map->get($dataRefName) : null;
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
     * A <ph> already in the source that looks like a layer 2 tag (a dataRef ctype and an x-orig) is wrapped in a layer 2
     * tag of its own, with the whole source tag in x-orig. Otherwise restore() would decode its x-orig as if replace()
     * had written it, and the tag would not come back as it was. A source tag never needs these attributes.
     *
     * @param string $rawTag
     *
     * @return string|null null when the tag is not such a tag, or when restore() could not write the wrapper back
     * @throws DOMException
     * @throws InvalidXmlException
     * @throws XmlParsingException
     */
    private function getLayer2TagInTheSource(string $rawTag): ?string
    {
        if (!str_contains($rawTag, 'x-orig') || !self::hasAnyLayer2CType($rawTag)) {
            return null;
        }

        $attributes = self::getTagAttributes($rawTag);

        if (empty($attributes['x-orig']) || !CTypeEnum::isLayer2Constant(strtolower($attributes['ctype'] ?? ''))) {
            return null;
        }

        $ctype = CTypeEnum::ORIGINAL_PH_OR_NOT_DATA_REF->value;

        return self::isOriginalTag($ctype, $rawTag) ? $this->getNewTagString($rawTag, $attributes['id'] ?? null, $rawTag, $ctype) : null;
    }

    /**
     * Whether the string may hold a layer 2 ctype (CTypeEnum::isLayer2Constant()): a cheap pre-check, the decoded
     * ctype is checked afterwards. A ctype written with character references is not looked for.
     */
    private static function hasAnyLayer2CType(string $string): bool
    {
        return preg_match('/x-(?:original_pc_|[a-z_]*data_ref)/i', $string) === 1;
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
                    // "\s" also takes a Unicode space (ex. U+1680), which libxml reads as a name character: that closing
                    // tag is not the one XmlParser read, so the segment is returned as it is
                    if (!self::isOriginalTag(CTypeEnum::PC_CLOSE_DATA_REF->value, $rawTag)) {
                        throw new RuntimeException('Not a well-formed closing tag');
                    }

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

                // a tag that restore() would refuse is not converted, and neither is its closing tag
                if ($dataRefStart !== null && !self::isOriginalTag(CTypeEnum::PC_OPEN_DATA_REF->value, $rawTag)) {
                    $dataRefStart = null;
                }

                $openingStack[] = [
                    'id' => $attributes['id'] ?? null,
                    'dataRefEnd' => $dataRefStart === null ? null : $attributes['dataRefEnd'] ?? $dataRefStart,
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
        ), 'replacing the pc pairs');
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

                if (empty($attributes['x-orig'])) {
                    return $match[0];
                }

                // x-orig must hold exactly the tag its ctype was made from: anything else is not written to the target
                return self::decodeOriginalTag($attributes['ctype'] ?? '', $attributes['x-orig']) ?? $match[0];
            },
            $string
        ), 'restoring the layer 2 tags');
    }

    /**
     * Whether $tag is the tag a layer 2 ctype can be made from: the shape of getOriginalTagRegex() and well-formed.
     * The producers of layer 2 tags (replace() and the DataRefReplace filter) convert only such a tag, and their
     * consumers (restore() and the DataRefRestore filter) write back only such a tag, so the two sides agree.
     *
     * @param string $ctype
     * @param string $tag
     *
     * @return bool false for a ctype without an original tag, or for invalid UTF-8
     * @throws RuntimeException when PCRE fails
     */
    public static function isOriginalTag(string $ctype, string $tag): bool
    {
        $originalTagRegex = self::getOriginalTagRegex($ctype);

        // invalid UTF-8 is not a tag (the /u regex below would fail on it as a PCRE error)
        if ($originalTagRegex === null || preg_match('//u', $tag) !== 1) {
            return false;
        }

        $isOriginalTag = preg_match($originalTagRegex, $tag);

        if ($isOriginalTag === false) {
            throw self::pcreFailure('checking an original tag');
        }

        return $isOriginalTag === 1 && self::isWellFormedTag($tag);
    }

    /**
     * The original tag kept base64-encoded in a layer 2 <ph> (x-orig, or equiv-text when there is no x-orig), or null
     * when it is not valid base64 or not the tag its ctype is made from (see isOriginalTag()).
     *
     * @param string $ctype
     * @param string $base64
     *
     * @return string|null
     * @throws RuntimeException when PCRE fails
     */
    public static function decodeOriginalTag(string $ctype, string $base64): ?string
    {
        $tag = base64_decode($base64, true);

        return $tag !== false && self::isOriginalTag($ctype, $tag) ? $tag : null;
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
     * Whether libxml reads the tag (attribute names, quotes, entities, characters, duplicate attributes). replace() runs
     * this check on every tag it converts and restore() on every tag it writes back, so a tag that cannot be restored is
     * never converted. A closing tag is parsed after an opening one, an opening tag before its closing one.
     * The attributes are still read with XmlParser (getTagAttributes()), so the display values keep its decoding.
     *
     * Not XmlParser: it strips the C0 control characters (raw or as a reference, tab, LF and CR included) before libxml
     * sees the string. Decided on the return value only: an undeclared XLIFF 2 module prefix (fs:fs="b") logs a
     * namespace error, but the tag parses and must round-trip.
     *
     * @param string $tag
     *
     * @return bool
     */
    private static function isWellFormedTag(string $tag): bool
    {
        $previous = libxml_use_internal_errors(true);

        try {
            $xml = str_starts_with($tag, '</') ? '<pc>' . $tag : self::closeTag($tag);

            return (new DOMDocument())->loadXML('<_r>' . $xml . '</_r>', LIBXML_NONET) !== false;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    /**
     * Whether the regexes of replace() read the same markup as XmlParser, which checked the segment.
     *
     * XmlParser removes some characters before parsing (see xmlParserView()). One of them in the syntax of a
     * tag, a comment, a CDATA section or a processing instruction ("</p\tc>", "<!\t--", "-\t->", "</pc&#x1;>") makes
     * XmlParser read markup that the regexes do not see, or the other way round: the pc pairs and the tags in a comment
     * would then differ. So the markup the regexes find in the segment, with those characters removed, must be the
     * markup they find in the segment XmlParser read. In an attribute value such a character changes nothing here:
     * the tag that holds it is refused on its own by isOriginalTag(), while the other tags are still converted.
     *
     * @param string $segment
     *
     * @return bool
     */
    private static function readsLikeXmlParser(string $segment): bool
    {
        $xmlParserView = self::xmlParserView($segment);

        if ($xmlParserView === $segment) {
            return true;
        }

        if (preg_match_all(self::MARKUP_TOKEN_REGEX, $segment, $raw) === false
            || preg_match_all(self::MARKUP_TOKEN_REGEX, $xmlParserView, $read) === false) {
            throw self::pcreFailure('readsLikeXmlParser');
        }

        return array_map(self::xmlParserView(...), $raw[0]) === $read[0];
    }

    /**
     * The string libxml reads when XmlParser parses the given one: AbstractParser::removeNotPrintableChars() removes the
     * raw control characters (TAB, LF and CR included) first, then the hexadecimal references to a control character
     * it finds in what is left (upper case, at most one leading zero: "&#x1;", "&#x01;", "&#x1F;").
     * Same steps in the same order, since a reference can be made by the first step ("&#x\t1;").
     *
     * @param string $string
     *
     * @return string
     */
    private static function xmlParserView(string $string): string
    {
        $string = preg_replace(AbstractParser::REGEXP_ASCII, '', $string) ?? throw self::pcreFailure('xmlParserView');

        if (preg_match_all(AbstractParser::REGEXP_ENTITIES, $string, $matches) === false) {
            throw self::pcreFailure('xmlParserView');
        }

        foreach ($matches[1] as $value) {
            $byte = sprintf('%02X', hexdec($value));

            if (!preg_match('/^(?:[01][0-9A-F]|7F)$/', $byte)) {
                continue;
            }

            $regex = $byte[0] === '0' ? '/&#x0?' . $byte[1] . ';/u' : '/&#x' . $byte . ';/u';
            $string = preg_replace($regex, '', $string) ?? throw self::pcreFailure('xmlParserView');
        }

        return $string;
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
        return XmlParser::parse(self::closeTag($tag), true)[0]->attributes ?? [];
    }

    /**
     * A self-closed tag as it is, an opening tag followed by its closing tag, so either one parses alone
     */
    private static function closeTag(string $tag): string
    {
        return str_ends_with($tag, '/>') ? $tag : $tag . '</' . (preg_match('/^<([^\s>\/]+)/', $tag, $tagName) ? $tagName[1] : '') . '>';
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
