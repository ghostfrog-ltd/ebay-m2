<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Model\ModelKey\Rules;

/**
 * Guitar effects pedals: one key per tracked model, such as "pedal-boss-ds-1" or "pedal-strymon-timeline".
 *
 * Only the models below are keyed; anything else is unknown. A title must name the maker, so clones and
 * "DS-1 style" builds by other brands stay out. A title naming two tracked models is a lot. Boss Waza Craft
 * pedals are their own models, and Japanese-made Boss pedals get a "-japan" key because they sell higher.
 * Faulty and untested pedals keep their key: comps eligibility values them only against other faulty sales.
 */
final class Pedals
{
    public const SOURCE = 'ebay-pedals';

    private const BRANDS = [
        'boss' => '\bboss\b',
        'ehx' => '\b(?:electro[- ]?harmonix|ehx)\b',
        'mxr' => '\bmxr\b',
        'ibanez' => '\bibanez\b',
        'tc-electronic' => '\b(?:t\.?\s?c\.?\s?electronics?|tc)\b',
        'strymon' => '\bstrymon\b',
        'fulltone' => '\bfulltone\b',
        'xotic' => '\bxotic\b',
        'jhs' => '\bjhs\b',
        'digitech' => '\bdigi-?tech\b',
        'line6' => '\bline ?6\b',
    ];

    /** Boss model codes. Waza Craft versions end in "w"; DD-3T, RC-30, DS-1X and the like are not tracked. */
    private const BOSS = ['ds-1', 'sd-1', 'bd-2', 'od-3', 'mt-2', 'dd-3', 'dd-7', 'dd-8', 'dd-200', 'rc-1', 'rc-3',
        'rc-5', 'ch-1', 'rv-6', 'tu-3', 'ds-1w', 'sd-1w', 'bd-2w', 'dm-2w'];

    /** Per brand: model => [pattern, pattern that makes it another version, variant suffixes => pattern]. */
    private const MODELS = [
        'ehx' => [
            'big-muff-pi' => ['\bbig ?muff\b',
                '\b(?:little|nano|deluxe|bass|op[- ]?amp|russian|sovtek|triangle|ram.?s ?head|germanium|double|wicker|green)\b'],
            'soul-food' => ['\bsoul ?food\b', '\b(?:bass|pog|jhs)\b'],
            'holy-grail' => ['\bholy ?grail\b', '\b(?:nano|max|neo|plus)\b|grail ?\+'],
            'pog2' => ['\bpog ?(?:2|ii)\b'],
            'canyon' => ['\bcanyon\b'],
            'memory-man' => ['\bmemory ?man\b', '\b(?:1100|550|tt|hazarai|xo|nano)\b', ['deluxe' => '\b(?:deluxe|dmm)\b']],
        ],
        'mxr' => [
            'phase-90' => ['\bphase ?90\b|\bm-?101\b', 'evh|\b(?:eddie|van halen|mini|phase 99|csp-?099)\b', ['script' => '\bscript\b']],
            'carbon-copy' => ['\bcarbon ?copy\b|\bm-?169\b', '\b(?:deluxe|mini|bright)\b|\bm-?(?:269|299)\b'],
            'dyna-comp' => ['\bdyna ?comp\b|\bm-?102\b', '\b(?:mini|deluxe|bass)\b|\bm-?(?:228|282|291)\b',
                ['script' => '\bscript\b']],
            'distortion-plus' => ['\bdistortion ?(?:\+|plus)|\bm-?104\b'],
            'analog-chorus' => ['\banalog(?:ue)? chorus\b|\bm-?234\b', '\bbass\b'],
        ],
        'ibanez' => [
            'ts9' => ['\bts-?9\b(?!\s?(?:dx|b)\b)'],
            'ts808' => ['\bts-?808\b(?!\s?(?:hw|dx)\b)', '\b(?:hand ?wired|mini)\b'],
        ],
        'tc-electronic' => [
            'hall-of-fame-2' => ['\b(?:hall of fame|hof) ?(?:2|ii)\b', '\b(?:mini|x4)\b'],
            'flashback-2' => ['\bflashback ?(?:2|ii)\b', '\b(?:mini|x4|triple)\b'],
            'polytune-3' => ['\bpoly ?tune ?(?:3|iii)\b', '\bmini\b'],
        ],
        'strymon' => [
            'el-capistan' => ['\bel ?capistan\b'],
            'flint' => ['\bflint\b'],
            'deco' => ['\bdeco\b'],
            'bigsky' => ['\bbig ?sky\b', '\bmx\b'],
            'timeline' => ['\btimeline\b', '\bmx\b'],
        ],
        'fulltone' => ['ocd' => ['\bocd\b', '\b(?:ge|germanium)\b']],
        'xotic' => ['ep-booster' => ['\bep[- ]?boost(?:er)?\b']],
        'jhs' => ['morning-glory' => ['\bmorning ?glory\b']],
        'digitech' => [
            'whammy' => ['\bwhammy\b', '\b(?:dt|ricochet|bass|wh-?[1-4]|xp[- ]?\d+|gen(?:eration)? ?[1-4]|[1-4](?:st|nd|rd|th) gen\w*)\b'
                . '|\bwhammy\W*(?:i{1,3}|iv|[1-4])\b'],
        ],
        'line6' => [
            'dl4' => ['\bdl-?4\b', '\b(?:m13|m9|m5|mm4|fm4|dm4)\b', ['mkii' => '\b(?:mk|mark) ?(?:ii|2)\b']],
            'hx-stomp' => ['\bhx ?stomp\b', '\bxl\b'],
        ],
    ];

    /** Not a single working-or-faulty pedal: parts, packaging, power, boards, clones, mods and lots. */
    private const NOT_THE_PEDAL = '~\b(?:(?:box|manual|instructions|case|adapter|adaptor|psu) only|empty box|'
        . '(?:adapter|adaptor|psu|power supply|charger|cable|lead)s? (?:for|to suit|fits)|'
        . '(?<!with |w/ |\+ |& |and |inc |incl )power supply|pedal ?boards?|knobs?|foot ?switch(?:es)?|'
        . 'clones?|kits?|diy|replicas?|style|type|inspired|stickers?|(?:job )?lots?|bundles?|copy of|based on|'
        . 'pcbs?|enclosures?|mod|modded|modified|keeley|analog ?man|wampler|daisy ?chain|splitters?|pedal ?train|'
        . 'battery (?:cover|lid|door)|lids?|spst|dpdt|tactile|screen protector|presets?|flash drive|mouse|'
        . 'compatible|controller for|for (?:boss|strymon|ibanez|mxr|line ?6|tc|ehx|electro|digitech|fulltone)|'
        // Anniversary, limited and signature editions sell apart from the standard pedal.
        . 'anniversary|limited edition|special edition|signature|b50a|'
        // Makers of budget copies of the tracked pedals.
        . 'behringer|joyo|mooer|donner|caline|rowin|azor|ammoon|nux|kokko|biyang|harley benton|tone city|'
        . 'sonicake|m-vave|lekato)\b~';

    public static function key(array $attrs, string $title): string
    {
        $title = mb_strtolower($title);
        if (preg_match(self::NOT_THE_PEDAL, $title)) {
            return 'unknown';
        }
        $brands = $title . ' ' . mb_strtolower(is_string($attrs['Brand'] ?? null) ? $attrs['Brand'] : '');
        $text = $title . ' ' . mb_strtolower(is_string($attrs['Model'] ?? null) ? $attrs['Model'] : '');

        $found = [];
        foreach (self::BRANDS as $brand => $pattern) {
            if (!preg_match('~' . $pattern . '~', $brands)) {
                continue;
            }
            $models = $brand === 'boss' ? self::boss($text) : self::models(self::MODELS[$brand], $text);
            foreach ($models as $model) {
                $found['pedal-' . $brand . '-' . $model] = true;
            }
        }
        $key = count($found) === 1 ? (string)array_key_first($found) : '';
        // A pedal outside the tracked list, such as a DD-3T or a Little Big Muff, is not the tracked model.
        return $key === '' || preg_match('~-(?:other|untracked)-~', $key) ? 'unknown' : $key;
    }

    /** @return list<string> every model the text names; an untracked Boss code means another pedal */
    private static function boss(string $text): array
    {
        // "DD-3T", "DD3 T" and "DS-1-4A" are other pedals; a serial number such as "t0587..." is not a suffix.
        $code = '~\b(ds|sd|bd|od|mt|dd|rc|ch|rv|tu|dm)[- ]?(\d{1,3})(?:([a-z]{1,3})| (w|t|x))?(-\d[a-z])?\b~';
        preg_match_all($code, $text, $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
        $codes = [];
        foreach ($matches as $match) {
            $codes[$match[1] . '-' . $match[2] . ($match[3] ?? $match[4] ?? '') . ($match[5] ?? '')] = true;
        }
        if (count($codes) !== 1) {
            return array_keys($codes);
        }
        $code = (string)array_key_first($codes);
        if (preg_match('~\bwaza\b~', $text) && !str_ends_with($code, 'w') && in_array($code . 'w', self::BOSS, true)) {
            $code .= 'w';
        }
        if (!in_array($code, self::BOSS, true)) {
            return ['untracked-' . $code];
        }
        if (!str_ends_with($code, 'w') && preg_match('~\b(?:japan|japanese|mij)\b~', $text)) {
            $code .= '-japan';
        }
        return [$code];
    }

    /** @return list<string> */
    private static function models(array $models, string $text): array
    {
        $found = [];
        foreach ($models as $model => $rule) {
            [$pattern, $other, $variants] = $rule + [null, null, []];
            if (!preg_match('~' . $pattern . '~', $text)) {
                continue;
            }
            if ($other !== null && preg_match('~' . $other . '~', $text)) {
                $found[] = 'other-' . $model;
                continue;
            }
            foreach ($variants as $suffix => $variant) {
                if (preg_match('~' . $variant . '~', $text)) {
                    $model .= '-' . $suffix;
                    break;
                }
            }
            $found[] = $model;
        }
        return $found;
    }
}
