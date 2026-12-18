## dataRef replacement

Xliff 2.0 standard supports `originalData` to map special data in source and target.

### `<ph>`,`<sc>` and `<ec>` tags

These three tag use `dataRef` attribute to link content from `originalData`. Take a look at the example:

```xml
<?xml version='1.0' encoding='UTF-8'?>
<xliff xmlns="urn:oasis:names:tc:xliff:document:2.0" xmlns:mda="urn:oasis:names:tc:xliff:metadata:2.0" xmlns:slr="urn:oasis:names:tc:xliff:sizerestriction:2.0" xmlns:memsource="http://www.memsource.com/xliff2.0/1.0" version="2.0" memsource:wfLevel="1" srcLang="en-us" trgLang="bn-bd">
    <file id="0MbMo42dByuvf0mv1_dc6:0-0" memsource:taskId="0MbMo42dByuvf0mv1_dc6" canResegment="no" original="7cf155ce-rtapi.xml">
        <slr:profiles generalProfile="xliff:codepoints"/>
        <unit id="0">
            <originalData>
                <data id="source1">${AMOUNT}</data>
                <data id="source2">${RIDER}</data>
            </originalData>
            <segment id="0" state="initial">
                <source>Did you collect <ph id="source1" dataRef="source1"/> from <ph id="source2" dataRef="source2"/>?</source>
                <target></target>
            </segment>
        </unit>
    </file>
</xliff>
```

`Matecat\SubFiltering\Utils\DataRefReplacer` class is capable to introduce a `equiv-text` (with the base64 encoded corresponding value) within `<ph>`,`<sc>` and `<ec>` tags:

```php

// ...
use Matecat\SubFiltering\Utils\DataRefReplacer;

// provide original data map
$map = [
    'source1' => '${AMOUNT}',
    'source2' => '${RIDER}',
];

$dataReplacer = new DataRefReplacer($map);

$string = 'Did you collect <ph id="source1" dataRef="source1"/> from <ph id="source2" dataRef="source2"/>?';

$replaced = $dataReplacer->replace($string);

// $replaced is:
// Did you collect <ph id="source1" dataRef="source1" equiv-text="base64:JHtBTU9VTlR9"/> from <ph id="source2" dataRef="source2" equiv-text="base64:JHtSSURFUn0="/>?

```

Please note that `<ec>` and `<sc>` tags are converted to `<ph>` tags (needed by Matecat); in this case another special attribute (`dataType`) is added just before `equiv-text`:

```php

// ...
use Matecat\SubFiltering\Utils\DataRefReplacer;

// provide original data map
$map = [
    'd1' => '&lt;br\/&gt;',
];

$dataReplacer = new DataRefReplacer($map);

$string = '<ph id="source1" dataRef="source1"/> lorem <ec id="source2" dataRef="source2"/> ipsum <sc id="source3" dataRef="source3"/> changed';
     
$replaced = $dataReplacer->replace($string);

// $replaced is:
// <ph id="source1" dataRef="source1" equiv-text="base64:JHtyZWNpcGllbnROYW1lfQ=="/> lorem <ph id="source2" dataRef="source2" dataType="ec" equiv-text="base64:QmFiYm8gTmF0YWxl"/> ipsum <ph id="source3" dataRef="source3" dataType="sc" equiv-text="base64:TGEgQmVmYW5h"/> changed
```

### `<pc>` tag

This tag uses `dataRefStart` and `dataRefEnd` attributes.

```xml
<?xml version="1.0"?>
<xliff xmlns="urn:oasis:names:tc:xliff:document:2.0" version="2.0" srcLang="en-US" trgLang="it-IT" xmlns:its="http://www.w3.org/2005/11/its" xmlns:itsxlf="http://www.w3.org/ns/its-xliff/" its:version="2.0">
    <file id="f1" original="/home/afalappa/Documenti/filters-sample-docs/markdown/prova.md">
        <unit id="tu1">
            <segment>
                <source xml:space="preserve">Titolo del documento</source>
            </segment>
        </unit>
        <unit id="tu2">
            <originalData>
                <data id="d1">_</data>
                <data id="d2">**</data>
                <data id="d3">`</data>
            </originalData>
            <segment>
                <source xml:space="preserve">Testo libero contenente <pc id="3" dataRefEnd="d1" dataRefStart="d1"><pc id="4" dataRefEnd="d2" dataRefStart="d2">grassetto + corsivo</pc></pc></source>
            </segment>
        </unit>
    </file>
</xliff>
```

In this case `DataRefReplacer` replaces `<pc>` tags with fictional `<ph>` tags to be consumed by Matecat UI. As `<pc>` are classic opening-closing tags, its id like `1` is splitted in `1_1` and
 `1_2` in the two new `<ph>` tags. Take a look at the example below:

```php

// ...
use Matecat\SubFiltering\Utils\DataRefReplacer;

$map = [
    'd1' => '_',
    'd2' => '**',
    'd3' => '`',
];

$dataReplacer = new DataRefReplacer($map);

$string = 'Testo libero contenente <pc id="3" dataRefEnd="d1" dataRefStart="d1"><pc id="4" dataRefEnd="d2" dataRefStart="d2">grassetto + corsivo</pc></pc>';

$replaced = $dataReplacer->replace($string);

// $replaced is:
// Testo libero contenente <ph id="3_1" dataType="pcStart" originalData="PHBjIGlkPSIzIiBkYXRhUmVmRW5kPSJkMSIgZGF0YVJlZlN0YXJ0PSJkMSI+" dataRef="d1" equiv-text="base64:Xw=="/><ph id="4_1" dataType="pcStart" originalData="PHBjIGlkPSI0IiBkYXRhUmVmRW5kPSJkMiIgZGF0YVJlZlN0YXJ0PSJkMiI+" dataRef="d2" equiv-text="base64:Kio="/>grassetto + corsivo<ph id="4_2" dataType="pcEnd" originalData="PC9wYz4=" dataRef="d2" equiv-text="base64:Kio="/><ph id="3_2" dataType="pcEnd" originalData="PC9wYz4=" dataRef="d1" equiv-text="base64:Xw=="/>

```

In this case a special `originalData` attribute is appended to each `<ph>` generated tag to restore original `<pc>` tag (see below).

### `<pc>` tag with missing `dataRefStart` or `dataRefEnd` attributes

In case of missing `dataRefStart` or `dataRefEnd` attributes, `DataRefReplacer` will assume that missing attributes have the same value of the corresponding ones. Example:

```php

// ...
use Matecat\SubFiltering\Utils\DataRefReplacer;

$map = [
    'd1' => '&lt;br\/&gt;',
];

$dataReplacer = new DataRefReplacer($map);

$string = 'Text <pc id="d1" dataRefEnd="d1">Uber Community Guidelines</pc>.';

$replaced = $dataReplacer->replace($string);

// the string is considered as it were:
// Text <pc id="d1" dataRefStart="d1" dataRefEnd="d1">Uber Community Guidelines</pc>.
// $replaced is:
// Text <ph id="d1_1" dataType="pcStart" originalData="PHBjIGlkPSJkMSIgZGF0YVJlZkVuZD0iZDEiPg==" dataRef="d1" equiv-text="base64:Jmx0O2JyXC8mZ3Q7"/>Uber Community Guidelines<ph id="d1_2" dataType="pcEnd" originalData="PC9wYz4=" dataRef="d1" equiv-text="base64:Jmx0O2JyXC8mZ3Q7"/>.
```

### `null` values in originalData map

If the `originalData` map contains `null` values like this one:

```php
$map = [
    'source1' => null
];
```

Then the `DataRefReplacer` will replace the corresponding tag with a `NULL` string. Example:

```php
// ...
use Matecat\SubFiltering\Utils\DataRefReplacer;

$map = [
    'd1' => null
];

$dataReplacer = new DataRefReplacer($map);

$string = '<ph dataRef="d1" id="d1"/> ciao';

$replaced = $dataReplacer->replace($string);

// $replaced is:
// <ph dataRef="d1" id="d1" equiv-text="base64:TlVMTA=="/> ciao

```

## Restoring original content

`DataRefReplacer` is also capable to restore original content.

### restoring `<ph>` tags

```php

//...
use Matecat\SubFiltering\Utils\DataRefReplacer;

// provide original data map
$map = [
    'source1' => '${AMOUNT}',
    'source2' => '${RIDER}',
];

$dataReplacer = new DataRefReplacer($map);

$string = 'Did you collect <ph id="source1" dataRef="source1" equiv-text="base64:JHtBTU9VTlR9"/> from <ph id="source2" dataRef="source2" equiv-text="base64:JHtSSURFUn0="/>?';

$restored = $dataReplacer->restore($string);

// $restored is:
// Did you collect <ph id="source1" dataRef="source1"/> from <ph id="source2" dataRef="source2"/>?

```

### restoring `<pc>` tags

```php

//...
use Matecat\SubFiltering\Utils\DataRefReplacer;

// provide original data map
$map = [
    'd1' => '&lt;br\/&gt;',
];

$dataReplacer = new DataRefReplacer($map);

$string = 'Text <ph id="d1_1" dataType="pcStart" originalData="PHBjIGlkPSJkMSIgZGF0YVJlZlN0YXJ0PSJkMSI+" dataRef="d1" equiv-text="base64:Jmx0O2JyXC8mZ3Q7"/>Uber Community Guidelines<ph id="d1_2" dataType="pcEnd" originalData="PC9wYz4=" dataRef="d1" equiv-text="base64:Jmx0O2JyXC8mZ3Q7"/>.';

$restored = $dataReplacer->restore($string);

// $restored is:
// Text <pc id="d1" dataRefStart="d1">Uber Community Guidelines</pc>.
```

### What `restore()` writes back, and when it throws

- A Matecat layer 2 `<ph>` is replaced with the tag kept in its `x-orig` only when that tag is the one its `ctype` is made from,
  and only when libxml reads that tag. `replace()` runs the same libxml check on every tag before converting it, so a tag
  that `restore()` would refuse is never converted: it stays as it is, like a tag with no dataRef in the map. Anything else (other markup,
  text, two tags, an undeclared entity, a duplicate attribute, a control character, a name that is not an XML name, invalid
  base64 or UTF-8) leaves the layer 2 `<ph>` as it is.

  | `ctype` | `x-orig` must hold |
  |---|---|
  | `x-ph_data_ref`, `x-original_ph_no_data_ref` | `<ph .../>` |
  | `x-sc_data_ref` | `<sc .../>` |
  | `x-ec_data_ref` | `<ec .../>` |
  | `x-pc_sc_data_ref` | `<pc .../>` |
  | `x-pc_open_data_ref` | `<pc ...>` |
  | `x-original_pc_open` | `<pc ...>` or `<pc .../>` |
  | `x-pc_close_data_ref`, `x-original_pc_close` | `</pc>` |

  The same check (`DataRefReplacer::isOriginalTag()`) runs wherever a layer 2 tag is written back: in the `DataRefRestore`
  filter for the `x-original_*` rows (`x-orig`, or `equiv-text` when there is no `x-orig`), and in `MateCatCustomPHToOriginalValue`
  for an `mtc_N` `<ph>` with any of these ctypes. The `DataRefReplace` filter runs it before converting a tag without a dataRef
  correspondence, so it never makes a layer 2 tag that would not be written back: such a tag stays as it is, and if one
  opening `<pc>` fails, no `<pc>` of the segment is converted, so the pairs stay balanced.

- `restore()` throws `RuntimeException` when PCRE fails on the segment (ex. `Backtrack limit exhausted`), instead of returning
  a string that still holds layer 2 tags. As before, it also throws on a segment that is not well-formed XML, except with an
  empty map: then it returns the segment as it is without parsing it (`restore('<pc>')` returns `<pc>`).
- When the map is not empty and the segment holds a dataRef attribute, `replace()` first removes the control characters
  that the file import and export remove (`RemoveDangerousChars::strip()`, see its docblock for what exactly). `XmlParser`
  strips them before parsing, so the tag regexes must read the same string: a control character in `</pc\x01>` or `<!\x01--`
  would otherwise hide that markup from them. So, for such a segment, `restore(replace($s)) === RemoveDangerousChars::strip($s)`:
  a control character disappears at the first save from the editor instead of at export, and the exported file is the same.
  Any other segment is returned by `replace()` exactly as it is, control characters included (`replace("a\x01b")` returns
  `"a\x01b"`): no regex runs on it.
- `XmlParser` also removes TAB, LF, CR and the hexadecimal references to a control character, which the segment keeps.
  So the tags, comments, CDATA sections and processing instructions the regexes find in the segment, with those characters
  removed, must be the ones they find in the segment `XmlParser` read. When one of those characters is in their syntax
  (`</p\tc>`, `<!\t--`, `-\t->`, `</pc&#x1;>`), the two differ and `replace()` returns the segment as it is. In an attribute value a TAB, LF or CR, raw or as a reference (`disp="a\tb"`, `disp="a&#x9;b"`), is legal
  and the tag is converted; only a reference XML forbids (`disp="a&#x1;b"`) makes its own tag fail the check above.
- `restore()` does not run that comparison: a whole-segment refusal there would leave layer 2 tags in a target that holds
  such markup next to them (`<!\t-- x --> <ph … x-orig="…"/>`), which master restores. So a layer 2 tag written inside
  `<!\t-- … -->` (a comment for `XmlParser` only) is restored too; the tag written back has passed the checks above and
  is comment text there. `replace()` never produces that input.
- The tag regexes end a tag name at XML whitespace only (space, TAB, LF, CR). `\s` would also take a Unicode space such as
  U+1680, which libxml reads as part of the name: `<ph\u{1680} dataRef="d1"/>` is not a `<ph>`, and stays as it is.
- `replace()` never throws: on any failure it returns the segment as it is (without those control characters, when the map is
  not empty and the segment holds a dataRef attribute).
- `XmlParser`'s cleaning step is protected, so `DataRefReplacer` repeats it; `XmlParserViewTest` compares the two on a corpus,
  so a matecat/xml-dom-parser release that changes it fails the tests.

### `disp` and `equiv` attributes

Inline codes can carry a display value: `disp`/`equiv` on `<ph>`, `<sc>` and `<ec>`, `dispStart`/`equivStart` (opening tag) and `dispEnd`/`equivEnd` (closing tag) on `<pc>`.

The value shown in `equiv-text` follows this priority: `disp` → `equiv` → the `originalData` value pointed by the dataRef. Empty attributes are skipped.
The value is encoded the same way as the `originalData` values (see `matecat/xliff-parser`), while `x-orig` always keeps the original tag, so the restore is unchanged:

```php
$dataReplacer = new DataRefReplacer(['d1' => '{name}']);

$dataReplacer->replace('Hello <ph id="1" dataRef="d1" disp="[Name]" equiv="NAME"/>');

// Hello <ph id="1" ctype="x-ph_data_ref" equiv-text="base64:W05hbWVd" x-orig="..."/>
```

The same rule applies to `<ph>` and `<pc>` tags without any dataRef correspondence (`x-original_ph_no_data_ref`, `x-original_pc_open`, `x-original_pc_close`): when a display value is present it is shown in place of the whole tag, and the original tag is kept in `x-orig`.

Pass `false` as the second constructor argument (`new DataRefReplacer($map, false)`) to ignore `disp`/`equiv` and always put the dataRef value in `equiv-text`, as before v4.2.0.
Use it when comparing source and target tags (a target can miss or localize `disp`) or when hashing segments (equal `disp` values can point to different `originalData`).
Opening `<pc>` tags with a slash in an attribute value (ex. `dispEnd="[/b]"`) are converted in both modes; before v4.2.0 they were left as they were.
