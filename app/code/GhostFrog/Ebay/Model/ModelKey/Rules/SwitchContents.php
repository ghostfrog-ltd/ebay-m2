<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Model\ModelKey\Rules;

/**
 * What comes with a Nintendo Switch, from the title and the seller's description. A console without its dock
 * sells for far less than a full kit, and many sellers say the dock is missing only in the description, so a
 * title on its own files those as full kits.
 *
 * The seller's plain statement that there is no dock wins over everything else. A mention of a dock on its own
 * says nothing ("only ever used in the dock", "dock missing its back cover", "plays on TV when docked").
 */
final class SwitchContents extends Rule
{
    public const FULL = 'full';
    public const NO_DOCK = 'no-dock';
    public const TABLET_ONLY = 'tablet-only';
    /** The title names Joy-Cons and no dock, and the description does not say either way. */
    public const WITH_JOYCONS = 'with-joycons';

    /** Words that may sit in front of an item: "the original Nintendo Switch TV dock". */
    private const QUALIFIERS = '(?:(?:the|a|an|any|its|my|our|original|official|genuine|nintendo|switch|oled|tv|hdmi|usb(?:-?c)?|'
        . 'ac|mains|wall|charging|power|white|black|additional|extra|other|spare|uk|third[ -]party|3rd[ -]party|'
        . 'separate|retail|outer|carry|carrying|wrist|left|right|two|both|2|1)\\s+)*';

    /** Not "no Joy-Con drift" or "left Joy-Con slot". plain() has made every spelling "joy-cons". */
    private const JOYCON = 'joy-cons\\b(?:\\s+controllers?\\b)?(?!\\s*(?:2\\s+)?(?:controllers?\\s+)?(?:stick|drift|grip|strap|charg|issue|fault|slot|rail|problem|connect|wrist))';

    /** The TV dock, not a Joy-Con charging dock or a part of the dock ("missing dock cover"). */
    private const DOCK = '(?<!joy-cons )(?<!controller )dock(?:ing)?\\b(?:\\s*(?:station|unit|port|set|box|stand|system))?\\b'
        . '(?!\\s*(?:back|rear|cover|flap|door|panel|lid|power\\s+(?:supply|adapt|cable|lead|cord|brick)|plug|issue|problem|fault))';

    /** Other things a seller lists next to the dock. */
    private const ITEM = '(?:dock(?:ing)?\\b(?:\\s+station)?|(?:original\\s+)?(?:box(?:es|ed)?|packaging)|chargers?|charging\\s+(?:cables?|leads?|bricks?|cords?|plugs?)|'
        . 'cables?|leads?|wires?|cords?|adapt[eo]rs?|plugs?|power(?:\\s+(?:supply|supplies|cables?|leads?|adapt[eo]rs?|bricks?|cords?|packs?))?|'
        . 'supply|hdmi|psu|joy-?\\s?cons?(?:\\s+(?:controllers?|grips?|straps?))?|controllers?|grips?|straps?|game\\s+cases?|games?|cases?|'
        . 'accessories|manuals?|(?:micro\\s*)?(?:sd|memory)\\s+cards?|stands?|kickstand|extras?|instructions)';

    private const NO = '(?:no|nor|missing|lacks|lacking|excluding|excludes|except(?:\\s+for)?|apart\\s+from|'
        . '(?<!with and )(?<!with or )(?<!with/)(?<!with & )without)';

    /** "does not come with", "don't have", "cannot find": the items that follow are not there. */
    private const NOT_HAVE = '(?:(?:do|does|did|is|are|will|can)\\s*(?:not|n\'?t)|don\'?t|doesn\'?t|didn\'?t|won\'?t|cannot|can\'?t|not|nor\\s+do\\s+i)\\s+'
        . '(?:currently\\s+|actually\\s+|be\\s+)?(?:includ(?:e|es|ed|ing)|come\\s+with|coming\\s+with|supplied\\s+with|have|got|find|sold\\s+with|contain)'
        . '(?:\\s+(?:any\\s+)?(?:accessories|extras|items)\\s+(?:such\\s+as|like))?\\s*:?';

    /** Whether a model key is valued as a Switch with its dock. The Lite never had one. */
    public static function keyHasDock(string $modelKey): bool
    {
        return preg_match('~^nintendo-switch-(?:base|oled|2|v[12](?:-unpatched)?)$~', strtolower(trim($modelKey))) === 1;
    }

    public static function read(string $titleText, array $attrs): string
    {
        $title = self::plain($titleText);
        $seller = self::plain(self::description($attrs));

        $noJoyCons = self::isMissing('(?:' . self::JOYCON . '|controllers\\b)', $title);
        $joyCons = (bool)self::search('\\bjoy-cons\\b|\\bcontrollers?\\b', $title);
        $namesJoyCons = !$noJoyCons && self::namesJoyCons($title);
        $alone = (bool)self::search('\\b(?:console|tablet|unit|screen|handheld|system)\\s*(?:/\\s*tablet\\s*)?(?:only|alone)\\b'
            . '|\\b(?:console|tablet)\\b[^,(]{0,25}\\bonly\\b|\\bjust\\s+the\\s+(?:console|tablet)\\b', $title);
        $titleDock = (bool)self::search('\\bdock(?:ing)?\\b', $title);
        $titleNoDock = self::isMissing(self::DOCK, $title);
        $noDock = $titleNoDock || self::isMissing(self::DOCK, $seller) || self::justJoyCons($seller)
            || (!$titleDock && self::justConsole($seller));

        if ($noJoyCons || ($alone && !$namesJoyCons)) {
            return self::TABLET_ONLY;
        }
        if ($noDock) {
            $justTablet = self::isMissing(self::JOYCON, $seller)
                || self::search('\\btablet\\s+(?:part\\s+of\\s+the\\s+console\\s+)?only\\b|\\bjust\\s+the\\s+tablet\\b(?!\\s*(?:and|&|\\+|with))', $seller);
            return !$joyCons && $justTablet ? self::TABLET_ONLY : self::NO_DOCK;
        }
        // "Tablet and Joy-Cons only, with 3rd party dock".
        if ($alone) {
            return $titleDock ? self::FULL : self::NO_DOCK;
        }

        $kit = $titleDock || self::search('\\bcomplete\\b|\\bboxed\\b|\\bin\\s+box\\b|\\bbundle\\b|\\bfull\\s+(?:kit|set)\\b'
            . '|\\ball\\s+accessories\\b|\\bcharger\\b', $title);
        if ($kit || self::listsDock($seller)) {
            return self::FULL;
        }
        // "OLED Console Tablet ... with Joy-Con": the tablet and its Joy-Cons named with nothing else is a
        // console without its dock. Such an OLED sold for £67 and £100 against a £155 median for the rest.
        if (self::search('\\btablet\\b', $title)) {
            return $joyCons ? self::NO_DOCK : self::TABLET_ONLY;
        }
        return $joyCons ? self::WITH_JOYCONS : self::FULL;
    }

    private static function description(array $attrs): string
    {
        $parts = [];
        foreach (['Trading Description', 'Trading ConditionDescription'] as $field) {
            if (is_scalar($attrs[$field] ?? null)) {
                $parts[] = (string)$attrs[$field];
            }
        }
        return implode(' . ', $parts);
    }

    /** Lower case with plain quotes and dashes. Stored descriptions lost their line breaks ("DockOfficial"). */
    private static function plain(string $text): string
    {
        $text = strtr($text, ['’' => "'", '‘' => "'", '`' => "'", '–' => ' - ', '—' => ' - ', '‑' => '-', '●' => '•', "\u{200B}" => ' ',
            "\u{00A0}" => ' ']);
        $text = preg_replace('~(?<=\p{Ll})(?=\p{Lu})|(?<=\bHDMI|\bDOCK|\bTV)(?=\p{Lu}\p{Ll})~u', ' ', $text) ?? '';
        $text = preg_replace('~\bjoy\s*-?\s*cons?\b~iu', 'joy-cons', $text) ?? '';
        return mb_strtolower(trim(preg_replace('~\s+~u', ' ', $text) ?? ''));
    }

    /** Whether the text says an item is not there, on its own or in a list of missing things. */
    private static function isMissing(string $item, string $text): bool
    {
        if ($text === '') {
            return false;
        }
        $wanted = self::QUALIFIERS . $item;
        $other = self::QUALIFIERS . self::ITEM;
        $join = '(?:\\s*[,/]\\s*(?:(?:and|or|nor|no|&)\\s+)?|\\s+(?:and|or|nor|&)\\s+)(?:no\\s+)?';
        // "dock, charger and cables", with the "and" needed: "includes dock, HDMI cable not included" has a dock.
        $tail = "(?:(?:$join$other)*(?:\\s*,)?\\s*(?:and|or|&|/)\\s*$other)?";
        // "The back cover of the dock is missing": the dock is there, so a dock named after "of" is passed over.
        $part = "\\b(?:from|of|on|for|in|to|off|behind|inside)\\s+$wanted(*SKIP)(*FAIL)|";
        return (bool)(
            self::search('\\b' . self::NO . "\\s+(?:$other$join)*$wanted(?!\\s+(?:is\\s+|are\\s+)?(?:needed|required))", $text)
            ?? self::search('\\b' . self::NOT_HAVE . "\\s*(?:$other$join)*$wanted(?!\\s+(?:is\\s+)?included)", $text)
            ?? self::search("\\bnot\\s+included\\s*(?:\\)?\\s*:[\\s•*\\-]*)?(?:$other\\s*[,;*•\\-/]*\\s*)*$wanted(?!\\s+(?:is\\s+)?included)", $text)
            ?? self::search($part . "\\b$wanted$tail\\s*(?:\\(|-)?\\s*(?:is\\s+|are\\s+)?(?:not\\s+|isn't\\s+|aren't\\s+)(?:be\\s+)?"
                . '(?:included|supplied|provided|available|with\\s+it)\\b', $text)
            // A slipped "no": "Docking station, charger or cables included". What is there is joined by "and".
            ?? self::search("\\b$wanted(?:\\s*,\\s*$other)*\\s+or\\s+$other\\s+included\\b", $text)
            ?? self::search("\\b(?:your|their)\\s+own\\s+(?:$other$join)*$wanted", $text)
            ?? self::search($part . "\\b$wanted$tail\\s+(?:is\\s+|are\\s+)?(?:missing|sold\\s+separately)\\s*(?:[.,;!)*]|\\-|and\\b|\$)", $text)
        );
    }

    /** "The console & Joy-Cons only", but not "console and Joy-Cons only and dock". */
    private static function justJoyCons(string $text): bool
    {
        return (bool)self::search('\\b(?:console|tablet|switch|unit)\\s*(?:and|&|\\+|with|/|,)\\s*(?:the\\s+|both\\s+|2\\s+|two\\s+)?'
            . '(?:[a-z\\-]+\\s+){0,2}(?:joy-cons|controllers?)\\s+only\\b(?!\\s*(?:and|with|&|\\+|,)|[^.]{0,20}\\bdock)', $text);
    }

    /**
     * "Console only, no charger or box", with no dock named anywhere. "Console only" by itself is not enough: on a
     * new boxed Switch 2 it means there is no game.
     */
    private static function justConsole(string $text): bool
    {
        return !str_contains($text, 'dock')
            && self::search('\\b(?:console|tablet|unit)(?:\\s+itself)?\\s+only\\b|\\b(?:only|just)\\s+the\\s+(?:console|tablet)\\b', $text)
            && self::search('\\b(?:no|without|nothing|not\\s+include(?:\\s+the|\\s+a|\\s+any)?)\\b[^.]{0,40}\\b(?:chargers?|accessories|cables?|power|psu|else|'
                . 'joy-cons\\b(?!\\s*(?:stick|drift)))', $text);
    }

    /** Whether the title names Joy-Cons as part of the sale, not a fault with them or the slot they fit. */
    private static function namesJoyCons(string $title): bool
    {
        return (bool)self::search('(?:\\b(?:with|and|w/|red|blue|white|gr[ea]y|neon|green|yellow|pink|purple|black|orange)\\s+|[+&]\\s*)'
            . self::JOYCON, $title);
    }

    /** Whether the description lists a dock among what is included, passing over "marks on the dock and case". */
    private static function listsDock(string $text): bool
    {
        $dock = self::QUALIFIERS . '(?<!joy-cons )dock(?:ing)?\\b(?:\\s*(?:station|unit|port|set|box))?\\b'
            . '(?!\\s*(?:power\\s+supply\\s*,?\\s*not\\b|for\\s+(?:\\w+\\s+)?(?:joy-cons|controllers?)))';
        return (bool)self::search('\\b(?:own|need|buy|have|has|in|on|into|from|use|using|via|without|works?\\s+(?:fine\\s+|perfectly\\s+)?with)\\s+'
            . $dock . '(*SKIP)(*FAIL)'
            . '|\\b(?:comes?\\s+with|includ(?:es?|ed|ing)|complete\\s+with|supplied\\s+with|sold\\s+with)\\s*:?\\s*' . $dock
            . '|(?:\\b(?:and|with)\\s|[,&+•*;:.)\\-]|\\b(?:controllers?|joy-cons|cables?|chargers?|leads?|grips?|straps?|adapt[eo]rs?|box|console)\\s)\\s*'
            . $dock . '\\s*(?:[,&+•*;.()/\\-]|$|(?:and|hdmi|power|charger|charging|ac|joy-cons|controllers?|original|official|cables?|leads?|box|'
            . 'grip|nintendo|if|up|region)\\b)', $text);
    }
}
