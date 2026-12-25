<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Model\ModelKey\Rules;

/**
 * VR headsets, one key per model, storage size and contents ("vr-meta-quest-3-512gb-headset-only"), and their
 * controllers and official parts ("accessory-vr-quest-2-controller-left").
 *
 * A headset sold without its controllers fetches a fraction of the full kit's price, so the seller's title and
 * description are both read for what is missing. When neither says whether the controllers are there, the key ends
 * in "-contents-unstated": on 25 December 2026 a quarter of such Quest 2s were priced like a bare headset.
 * Storage that is not stated leaves the size out of the key.
 * PC headsets that need base stations or sensors are kept apart by whether those come with them. Phone viewers,
 * straps, covers and other third-party extras, games, lots and consoles sold with a headset stay unknown.
 */
final class Vr
{
    public const SOURCE = 'ebay-vr';
    private const ACCESSORY = 'accessory-vr-';
    /** A Quest named without its number. */
    private const UNNUMBERED = 'quest-unnumbered';

    /** Model => [pattern, storage sizes it was sold with]. A match is removed, so list the longer name first. */
    private const MODELS = [
        'meta-quest-pro' => ['quest ?pro\b|\btouch pro\b'],
        'meta-quest-3s' => ['quest ?3 ?s\b', ['128', '256']],
        'meta-quest-3' => ['quest ?3\b', ['128', '512']],
        'meta-quest-2' => ['quest ?(?:2|ii)\b|\boculus 2\b', ['64', '128', '256']],
        'oculus-quest-1' => ['quest ?(?:1|i)\b|\boculus quest\b(?=.*\b(?:1st|first) gen)', ['64', '128']],
        'oculus-go' => ['\boculus ?go\b', ['32', '64']],
        'oculus-rift-s' => ['\brift ?s\b'],
        'oculus-dk2' => ['\bdk ?2\b|\bdevelopment kit 2\b'],
        'oculus-dk1' => ['\bdk ?1\b|\boculus (?:rift )?development kit\b'],
        'oculus-rift-cv1' => ['\brift(?: cv ?1)?\b|\bcv ?1\b'],
        'sony-psvr2' => ['\b(?:ps ?|playstation ?)vr ?2\b|\b(?:ps ?5|playstation ?5) (?:ps ?)?vr ?2?\b|\bvr ?2 sense\b'],
        'sony-psvr' => ['\b(?:ps ?|playstation ?)vr ?1?\b|\b(?:ps ?4|playstation ?4) (?:ps ?)?(?:vr|virtual reality)\b|\bcuh-?zvr[12]\b'],
        'htc-vive-pro-2' => ['\bvive pro ?2\b'],
        'htc-vive-pro-eye' => ['\bvive pro eye\b'],
        'htc-vive-pro' => ['\bvive pro\b|\bhtc pro\b'],
        'htc-vive-cosmos-elite' => ['\bvive cosmos elite\b'],
        'htc-vive-cosmos' => ['\bvive cosmos\b'],
        'htc-vive-xr-elite' => ['\bvive xr ?elite\b'],
        'htc-vive-focus-vision' => ['\bvive focus vision\b'],
        'htc-vive-focus-3' => ['\bvive focus 3\b'],
        'htc-vive-focus' => ['\bvive focus\b(?! ?plus)'],
        'htc-vive-focus-plus' => ['\bvive focus ?plus\b'],
        'htc-vive-flow' => ['\bvive flow\b'],
        'htc-vive' => ['\bvive\b'],
        'valve-index' => ['\bvalve ?index\b|\bindex (?:vr|controllers?|headset)\b'],
        'valve-steam-frame' => ['\bsteam ?frame\b', ['256', '1000']],
        'pico-4-ultra' => ['\bpico ?4 ?ultra\b'],
        'pico-4' => ['\bpico ?4\b', ['128', '256']],
        'pico-neo-3' => ['\bpico ?neo ?3\b'],
        'pico-neo-2' => ['\bpico ?neo ?2\b'],
        'hp-reverb-g2' => ['\breverb ?g2\b'],
        'hp-reverb-g1' => ['\breverb\b'],
        'samsung-odyssey-plus' => ['\bodyssey ?(?:\+|plus)'],
        'samsung-odyssey' => ['\bodyssey\b'],
        'acer-ah101' => ['\bah101\b|\bacer (?:windows )?mixed reality\b'],
        'lenovo-explorer' => ['\blenovo explorer\b'],
        'pimax-crystal-super' => ['\bcrystal super\b'],
        'pimax-crystal-light' => ['\bcrystal light\b'],
        'pimax-crystal' => ['\bpimax crystal\b'],
        'pimax-8k-x' => ['\bpimax (?:vision )?8k ?x\b'],
        'pimax-8k-plus' => ['\bpimax (?:vision )?8k ?(?:\+|plus)'],
        'pimax-5k-super' => ['\bpimax (?:vision )?5k ?super\b'],
        'pimax-5k-plus' => ['\bpimax (?:vision )?5k ?(?:\+|plus)'],
        'bigscreen-beyond-2e' => ['\b(?:bigscreen )?beyond 2e\b'],
        'bigscreen-beyond-2' => ['\bbigscreen beyond 2\b'],
        'bigscreen-beyond' => ['\bbigscreen beyond\b'],
        'varjo-xr-4' => ['\bvarjo xr-?4\b'],
        'varjo-xr-3' => ['\bvarjo xr-?3\b'],
        'varjo-aero' => ['\bvarjo aero\b'],
        'apple-vision-pro' => ['\bvision ?pro\b', ['256', '512', '1000']],
        'microsoft-hololens-2' => ['\bhololens 2\b'],
        'microsoft-hololens' => ['\bhololens\b'],
    ];

    /** Headsets that need base stations or sensors, whose kits sell for several times the bare headset. */
    private const TRACKED = ['oculus-rift-cv1', 'htc-vive', 'htc-vive-pro', 'htc-vive-pro-2', 'htc-vive-pro-eye',
        'htc-vive-cosmos-elite', 'valve-index', 'pimax-8k-x', 'pimax-8k-plus', 'pimax-5k-super', 'pimax-5k-plus',
        'bigscreen-beyond', 'bigscreen-beyond-2', 'bigscreen-beyond-2e'];

    /** Headsets that never came with controllers, so nothing about controllers is read into the key. */
    private const NO_CONTROLLERS = ['apple-vision-pro', 'microsoft-hololens', 'microsoft-hololens-2', 'oculus-dk1',
        'oculus-dk2', 'varjo-xr-3', 'varjo-xr-4', 'varjo-aero'];

    /** Never the headset or an official part of it, wherever the words appear. */
    private const NOT_TRACKED = '~\b(?:job ?lot|bulk|mother ?board|logic ?board|main ?board|pcb|flex(?: cable)?|disassembled|'
        . 'gear ?vr|cardboard|daydream|for smart ?phones?|classvr|treadmill|gaming (?:pc|chair)|haptic|'
        . 'ray-?bans?|smart ?glasses|dji|goggles? (?:n3|v2|2)|prescription|lens(?:es)? (?:inserts?|adapt[eo]rs?|protectors?|covers?)|'
        . 'empty|heat ?sink|illuminators?|proximity|ear ?muffs|brow pad|eye padding|inner face|face (?:bracket|eye mask)|power brick|storage box|head ?band only|'
        . 'accessor(?:y|ies) (?:set|pack|kit|item|for|compatible|including)|vr accessories|fit pack|protective|replacement parts?|repair parts|horn|'
        . 'headset (?:headphones|speakers?|cable)|link headset cable|incomplete|choose|goji|venom white|logitech|'
        . 'compatible with (?:the )?(?:oculus|meta|quest|playstation|ps ?vr|pico|htc)|box (?:only|and packaging|& packaging)|manual only|g-?un ?stock|skins?|stickers?|decals?)\b'
        . '|^\W*(?:for|compatible|accessories)\b|^\W*(?:[3-9]|\d\d) ?x\b|(?:gb|\bpro|\bgo|\bquest \w+) original box\W*$|(?<!for )\b(?:ps ?4|playstation ?4) (?:pro|slim)\b'
        . '|^\W*(?:[2-9]|two|three|four|pair of) ?x?\W+(?!controllers?\b|(?:oculus|valve|htc|meta|psvr|vive|index|touch)\b[^,]*\b(?:controllers|sensors|base ?stations)\b)(?=.*\bheadsets\b)'
        . '|\b(?:ps ?[45]|playstation ?[45]|xbox series \w)\b.{0,40}\b(?:(?:500 ?gb|825 ?gb|[12] ?tb)|(?<!& )(?<!and )console)\b~u';

    /** Things sold on their own beside headsets. The first one named before any headset is the item. */
    private const PART = '\b(?:(?:left|right)?controllers?|wands?|(?:head|elite|audio|halo|battery|hand|wrist|knuckle|comfort|deluxe)[ -]?(?:battery |audio )?(?:head )?straps?|'
        . 'headset straps?|straps?|headstap|headbands?|base ?stations?|light ?houses?|sensors?|(?:positional |motion )?trackers?|processor(?: unit| box)?|'
        . 'link box|breakout box|cables?|leads?|wires?|adapt[eo]rs?|power (?:suppl(?:y|ies)|banks?|adapt[eo]rs?)|psu|chargers?|charging|dock(?:s|ing)?|stands?|'
        . 'headset (?:stand|case|carrier|holder)|(?:carry(?:ing)?|travel|storage|protective|hard|zip\w*)[ -]?(?:\w+ )?(?:cases?|bags?)|cases?|bags?|covers?|'
        . 'face ?(?:pads?|plates?|masks?|cushions?|spacers?)|facial interfaces?|interface|spacers?|cushions?|foam|gaskets?|grips?|lens(?:es)?|'
        . 'speakers?|headphones?|earphones?|batter(?:y|ies)|fans?|remote(?: control\w*)?|front panel|panel|housing|shell|camera|games?|guns?|aim|'
        . 'screens?|displays?|light ?shield|knobs?|joysticks?|thumb ?sticks?|keyboard|vest|mounts?|(?<!full )(?<!complete )(?<!development )(?<!vr )kit)\b';

    /** Makers of extras. Only a reason to reject when the item itself is an extra. */
    private const THIRD_PARTY = '~\b(?:kiwi|bobo ?vr|bobo|amvr|kkcobvr|zyber\w*|anker|syntech|venom|esimen|aubika|globular|yoges|aodelan|dazed|'
        . 'geekria|jsaux|eyglo|maecker|vr ?cover|startrc|maxx|devaso|hibloks|nexigo|powera|insten|compatible|3rd party|third[ -]party|'
        . 'generic|style|unbranded|unofficial|non[- ]?oem|adjustable|adjustment|fits?|3d print\w*|custom|modded|silicone|design)\b|^\W*for\b~u';

    public static function key(array $attrs, string $titleText): string
    {
        $title = self::plain($titleText);
        if (preg_match(self::NOT_TRACKED, $title)) {
            return 'unknown';
        }
        $models = self::models($title);
        if ($models === [] && preg_match('~\b(?:vr|virtual reality|mixed reality|headset|oculus|quest|controllers?)\b~u', $title)) {
            $models = self::models(self::plain(self::text($attrs, 'Brand') . ' ' . self::text($attrs, 'Model')));
        }
        if ($models === []) {
            return 'unknown';
        }
        $part = self::part($title);
        if ($part !== null) {
            return self::accessory($title, $part, $models);
        }
        return count($models) === 1 ? self::headset($title, $models[0], $attrs) : 'unknown';
    }

    /** Lower case, plain punctuation, and the usual misspellings of the brand and model names. */
    private static function plain(string $text): string
    {
        $text = mb_strtolower(strtr($text, ['’' => "'", '‘' => "'", '–' => ' - ', '—' => ' - ', "\u{00A0}" => ' ', '™' => ' ', '®' => ' ']));
        $text = preg_replace([
            '~\bo[ck]+[uo]l[aui]s\b~u', '~\bquest(?:ion|s)?\b~u', '~\bquest (?:two|tow)\b~u', '~\bquest three\b~u', '~\bquest vr ?(?=[1-3])~u',
            '~\bquest[ -]*(?:meta |oculus |vr |headset )?(?=[1-3] ?s?\b(?! ?(?:x|games?|controllers?|straps?|months?|accessories)\b))~u', '~\s+~u',
        ], ['oculus', 'quest', 'quest 2', 'quest 3', 'quest ', 'quest ', ' '], $text) ?? '';
        // "Quest 3/3S", "Quest 2, 3 & 3S": spell the models out.
        for ($i = 0; $i < 3; $i++) {
            $text = preg_replace('~(quest [123] ?s?)(\s*(?:/|,|&|\+|and|or)\s*)(?=[123] ?s?\b(?! ?(?:x|games?|controllers?|straps?|months?|sensors?)\b))~u', '$1$2quest ', $text) ?? '';
        }
        return trim($text);
    }

    private static function text(array $attrs, string $field): string
    {
        return is_scalar($attrs[$field] ?? null) ? (string)$attrs[$field] : '';
    }

    /** @return list<string> every tracked model the text names */
    private static function models(string $text): array
    {
        $found = [];
        foreach (self::MODELS as $model => $rule) {
            $rest = preg_replace('~' . $rule[0] . '~u', ' # ', $text, -1, $count) ?? $text;
            if ($count > 0) {
                $found[] = $model;
                $text = $rest;
            }
        }
        // The first Quest had no number. "Meta Quest" alone could be any of them.
        if ($found === [] && preg_match('~\boculus quest\b~u', $text) && (!preg_match('~\bmeta\b~u', $text) || preg_match('~\bblack\b|\bmh-?b\b~u', $text))) {
            $found[] = 'oculus-quest-1';
        }
        // "Meta Quest 64GB with a Vive strap": a Quest of unknown number, not a Vive.
        if ($found !== [] && preg_match('~\bquest\b~u', $text) && !str_contains(implode(' ', $found), 'quest')) {
            $found[] = preg_match('~\bmeta\b~u', $text) ? self::UNNUMBERED : 'oculus-quest-1';
        }
        // A PlayStation headset's PS4 and PS5 both named: "PSVR2 ... PS5 VR".
        if (in_array('sony-psvr2', $found, true)) {
            $found = array_values(array_diff($found, ['sony-psvr']));
        }
        return $found;
    }

    /** The part for sale, when the title names one before it describes a headset; null for a headset. */
    private static function part(string $title): ?string
    {
        // Contents that are missing are not the item: "Quest 2 no charger", "without controllers".
        $text = preg_replace('~\b(?:damaged|broken) (?:cable|strap)\b|\b(?:no|without|missing)\s+(?:original |the |any |hand |touch |motion )*' . self::PART . '(?:\s*(?:,|/|&|or|and)\s*(?:no )?' . self::PART . ')*~u', ' ', $title) ?? $title;
        if (!preg_match('~' . self::PART . '~u', $text, $match, PREG_OFFSET_CAPTURE)) {
            return null;
        }
        $before = substr($text, 0, $match[0][1]);
        $headset = '\bheadsets?\b(?! ?(?:(?:head ?)?straps?|stand|case|carrier|carrying|holder|covers?|chargers?|ac power|power|face|facial|protector|storage))|\b\d+ ?[gt]b\b|\ball[ -]in[ -]one\b|\bstandalone\b|\bbundle\b|'
            . '\b(?:full|complete)(?: vr)? (?:kit|set|system)\b|\bvr system\b|\bmega pack\b';
        // "VR Headset Meta Quest 3 Elite Strap" is the strap: nothing joins it to the headset.
        $strap = str_starts_with($match[0][0], 'elite') && preg_match('~\bquest [23] ?s? (?:official )?$~u', $before);
        if (!$strap && preg_match('~' . $headset . '~u', $before)) {
            return null;
        }
        // "Quest 2 with Elite Strap", "Rift S + controllers": the extra is joined on to a model already named.
        if (preg_match('~(?:\b(?:with|w/|inc\w*|and|plus|comes)|[+&,(])[^+&,(]*$~u', $before, $join, PREG_OFFSET_CAPTURE)
            && self::models(substr($before, 0, $join[0][1])) !== []
            && self::models($join[0][0]) === []
        ) {
            return null;
        }
        return $match[0][0];
    }

    private static function headset(string $title, string $model, array $attrs): string
    {
        $said = $title . ' . ' . self::plain(self::text($attrs, 'Trading Description') . ' . ' . self::text($attrs, 'Trading ConditionDescription'));
        $key = 'vr-' . $model;
        if ($model === self::UNNUMBERED) {
            return 'unknown';
        }
        if ($model === 'apple-vision-pro' && preg_match('~\bm ?([25])\b~u', $title, $chip)) {
            $key .= '-m' . $chip[1];
        }
        $storage = self::storage($title, $model, $attrs);
        if ($storage !== '') {
            $key .= '-' . $storage;
        }
        if (str_contains($title, 'xbox edition')) {
            $key .= '-xbox-edition';
        }
        if (in_array($model, self::NO_CONTROLLERS, true)) {
            return $key;
        }

        $controllers = '(?:(?:the|any|a|touch|touch plus|motion|sense|hand|vr|move|original|oculus|meta) )*controllers?\b';
        $extras = '(?:(?:[\w-]+ ){0,2}[\w-]+ ?(?:,|/|&|or|and) ?(?:no )?){0,3}';
        // Not "the left controller is missing its wrist strap".
        $gone = '(?:are |is )?(?:not (?:included|supplied|available)|missing(?! (?:the|a|an|its|it\'s|their|one|both|wrist|battery|some)\b)|sold separately)\b';
        $noControllers = preg_match('~\b(?:no|without|missing|excluding|less) ' . $extras . $controllers . '(?! (?:drift|issues?|faults?|charger|charging|problems?))'
            . '|\b(?:not|n\'t|doesn\'t|does not|do not|don\'t) (?:include|come with|have|got|supplied with) ' . $extras . $controllers
            . '|(?<!left )(?<!right )(?<!hand )(?<!one )\bcontrollers? ' . $gone . '~u', $said);
        $alone = preg_match('~\b(?:headset|unit|visor|body|hmd)\b(?: (?:unit|and strap|\+ strap|itself))?[^\w,.+&]{0,4}only\b~u', $title)
            || preg_match('~\b(?:only|just) the (?:vr )?headset\b|\bheadset(?: unit)? only\b(?! (?:used|been|worn|tested|works))~u', $said);
        $one = preg_match('~\b(?:1|one|single|(?<!and )(?:left|right)(?:[ -]hand)?) (?:touch |motion |sense |working )?controller\b(?!s)~u', $title)
            && !preg_match('~\bleft\b.*\bright\b|\bright\b.*\bleft\b~u', $title);
        $one = $one || preg_match('~\b(?:left|right|one)(?:[ -]hand)? controller ' . $gone . '~u', $said);
        // The Go came with a single remote.
        if ($one && $model !== 'oculus-go') {
            return 'unknown';
        }
        if ($noControllers || $alone) {
            // "Headset only, with controllers" contradicts itself.
            return !$noControllers && preg_match('~\b(?:with|and|&|\+|w/) ?(?:2 |two |both |touch |motion |sense )*controllers\b~u', $title)
                ? 'unknown' : $key . '-headset-only';
        }
        if ($model === 'sony-psvr') {
            return $key . (preg_match('~\b(?:move|motion|2 ?x?|two)(?: motion)? (?:move )?controllers?\b|\bmoves\b|\bmove\b~u', $title) ? '-with-move' : '');
        }
        if (in_array($model, self::TRACKED, true)) {
            $stations = '\b(?:base ?stations?|light ?houses?|sensors?)\b';
            $noStations = preg_match('~\b(?:no|without|missing) (?:[\w-]+ ){0,2}' . $stations . '~u', $said);
            $hasControllers = preg_match('~\b(?:controllers|knuckles)\b~u', $title);
            $full = preg_match('~\b(?:full|complete)(?: vr)? (?:kit|set|system)\b~u', $title);
            if (!$noStations && ($full || ($hasControllers && preg_match('~' . $stations . '~u', $title)))) {
                return $key . '-full-kit';
            }
            return $key . ($hasControllers ? '-with-controllers' : '');
        }
        // Any mention left is of controllers that are there. Sealed and complete kits have everything.
        return $key . (preg_match('~\bcontrollers?\b|\bsealed\b|\bcomplete\b|\bbrand new\b|\ball accessories\b|\bfull (?:kit|set)\b~u', $said)
            ? '' : '-contents-unstated');
    }

    /** "128gb" when the title, or failing that eBay's storage field, names one size this model was sold in. */
    private static function storage(string $title, string $model, array $attrs): string
    {
        $sizes = self::MODELS[$model][1] ?? [];
        foreach ([$title, mb_strtolower(self::text($attrs, 'Storage Capacity'))] as $text) {
            preg_match_all('~\b(\d+) ?(gb|tb)\b~u', $text, $matches, PREG_SET_ORDER);
            $found = [];
            foreach ($matches as $match) {
                $gb = $match[2] === 'tb' ? $match[1] . '000' : $match[1];
                if (in_array($gb, $sizes, true)) {
                    $found[$gb] = true;
                }
            }
            if (count($found) === 1) {
                $gb = (string)array_key_first($found);
                return $gb === '1000' ? '1tb' : $gb . 'gb';
            }
            if ($found !== []) {
                return '';
            }
        }
        return '';
    }

    /** @param list<string> $models */
    private static function accessory(string $title, string $part, array $models): string
    {
        $has = static fn(string $pattern): bool => preg_match('~' . $pattern . '~u', $title) === 1;
        $is = static fn(string $model): bool => in_array($model, $models, true);
        if (preg_match(self::THIRD_PARTY, $title)) {
            return 'unknown';
        }
        if (str_starts_with($part, 'controller')) {
            return self::controller($title, $models);
        }
        $official = $has('\b(?:official|genuine|original|oem)\b') || $has('^\W*(?:brand )?(?:new |used |boxed )?(?:meta|oculus|sony|htc|valve|vive|playstation)\b');
        if (!$official) {
            return 'unknown';
        }
        $kind = match (true) {
            $has('\belite\b.*\bstrap|\bstrap\b.*\belite\b') && !$has('\b(?:case only|battery only)\b') => self::strap($title, $models),
            $has('\bdeluxe audio (?:head ?)?strap\b') && $is('htc-vive') => 'vive-deluxe-audio-strap',
            $has('\bbase ?stations?\b|\blight ?houses?\b') && !$has('\bchargers?\b|\b(?:base ?stations?|light ?houses?) (?:power|cable|mount|stand|bracket|12v)') => self::station($title),
            $has('\btrackers?\b') && array_filter($models, static fn(string $model): bool => str_starts_with($model, 'htc-vive')) !== [] => self::tracker($title),
            $has('\bsensors?\b') && $is('oculus-rift-cv1') => 'rift-cv1-sensor' . ($has('\bsensors\b|\b[23] ?x\b|\bpair\b') ? 's' : ''),
            $has('\bprocessor\b') && $is('sony-psvr') => 'psvr-processor-unit' . ($has('zvr2\b|\bv2\b') ? '-v2' : ($has('zvr1\b|\bv1\b') ? '-v1' : '')),
            $has('\bwireless adapt[eo]r\b') && ($is('htc-vive') || $is('htc-vive-pro')) => 'vive-wireless-adapter',
            $has('\bpc adapt[eo]r\b') && $is('sony-psvr2') => 'psvr2-pc-adapter',
            $has('\bcharging (?:station|dock)\b') && $is('sony-psvr2') => 'psvr2-charging-station',
            $has('\baim\b') && $is('sony-psvr') => 'psvr-aim-controller',
            default => '',
        };
        return $kind === '' ? 'unknown' : self::ACCESSORY . $kind;
    }

    /** @param list<string> $models */
    private static function controller(string $title, array $models): string
    {
        // Things for a controller, not the controller.
        if (preg_match('~\b(?:grips?|covers?|cases?|charg\w*|docks?|stands?|(?<!wrist )straps?|accessory|base ?stations?|sensors?|caps?|rings?|shell|housing|battery (?:door|lid|tray|compartment)|'
            . 'tray|joysticks?|thumb ?sticks?|buttons?|parts only for|mounts?|holders?|adapt[eo]rs?|extension|handles?|golf|tennis|gorilla|only fits)\b~u', $title)
        ) {
            return 'unknown';
        }
        if (preg_match('~\baim\b|\bgun\b~u', $title)) {
            return in_array('sony-psvr', $models, true) ? self::ACCESSORY . 'psvr-aim-controller' : 'unknown';
        }
        // Some headsets share their controllers.
        $names = [];
        foreach ($models as $model) {
            $names[match ($model) {
                'meta-quest-3', 'meta-quest-3s' => 'quest-3',
                'meta-quest-2' => 'quest-2',
                'oculus-quest-1', 'oculus-rift-s' => 'quest-1-rift-s',
                'meta-quest-pro' => 'touch-pro',
                'oculus-rift-cv1' => 'rift-cv1',
                'sony-psvr2' => 'psvr2-sense',
                'valve-index' => 'index',
                'htc-vive' => 'vive',
                'htc-vive-pro', 'htc-vive-pro-2', 'htc-vive-pro-eye' => 'vive-pro',
                'htc-vive-focus-3', 'htc-vive-xr-elite' => 'vive-focus-3',
                'pico-4' => 'pico-4',
                'hp-reverb-g2' => 'reverb-g2',
                default => 'other',
            }] = true;
        }
        if (preg_match('~\btouch pro\b|\bpro (?:touch |vr |hand )?controllers?\b~u', $title) && str_contains($models[0], 'quest')) {
            $names = ['touch-pro' => true];
        }
        // "Quest 1" and "Rift S" share a controller, so a first Rift named beside them is a loose description.
        if (count($names) !== 1 || isset($names['other'])) {
            return 'unknown';
        }
        $name = (string)array_key_first($names);
        $left = preg_match('~\bleft\b|\bl/h\b|\blh\b~u', $title);
        $right = preg_match('~\bright\b|\br/h\b|\brh\b~u', $title);
        $pair = preg_match('~\bpair\b|\bboth\b|\bset\b|\b(?:2|two)\b ?x? ?(?:\w+ ){0,3}controllers\b~u', $title);
        if (preg_match('~\bleft\W+(?:or\W+)?right\W+(?:or\W+)?pair\b|\bleft or right\b~u', $title)) {
            return 'unknown';
        }
        $which = match (true) {
            $pair || ($left && $right) => 'pair',
            (bool)$left => 'left',
            (bool)$right => 'right',
            str_starts_with($name, 'vive') && !preg_match('~\bcontrollers\b~u', $title) => 'single',
            (bool)preg_match('~\bcontrollers\b~u', $title) => 'pair',
            default => '',
        };
        return $which === '' ? 'unknown' : self::ACCESSORY . $name . '-controller-' . $which;
    }

    /** @param list<string> $models */
    private static function strap(string $title, array $models): string
    {
        $fits = array_values(array_unique(array_map(
            static fn(string $model): string => $model === 'meta-quest-3s' ? 'meta-quest-3' : $model,
            $models
        )));
        if (count($fits) !== 1 || !in_array($fits[0], ['meta-quest-2', 'meta-quest-3'], true) || preg_match('~\breplacement\b|\bhinge\b~u', $title)) {
            return '';
        }
        return substr($fits[0], 5) . '-elite-strap' . (preg_match('~(?<!no )(?<!without )(?<!non-)(?<!non )\bbattery\b~u', $title) ? '-battery' : '');
    }

    private static function station(string $title): string
    {
        $version = preg_match('~\b(?:v|version )?2(?:\.0)?\b(?! ?x)~u', preg_replace('~\b2 ?x\b|\bx ?2\b|\bvive pro 2\b~u', '', $title) ?? '') ? '-2-0'
            : (preg_match('~\b1\.0\b|\bv1\b~u', $title) ? '-1-0' : '');
        if ($version === '') {
            return '';
        }
        return 'base-station' . $version . (preg_match('~\bpair\b|\bstations\b|\blight ?houses\b|\b2 ?x\b|\bx ?2\b|\btwo\b~u', $title) ? '-pair' : '');
    }

    private static function tracker(string $title): string
    {
        if (preg_match('~\b(?:[2-9] ?x|x ?[2-9]|trackers|bundle|set|dongle only|straps?)\b~u', $title)) {
            return '';
        }
        return match (true) {
            str_contains($title, 'ultimate') => 'vive-tracker-ultimate',
            preg_match('~\b3(?:\.0)?\b~u', $title) === 1 => 'vive-tracker-3-0',
            preg_match('~\b2\.0\b|\b2018\b~u', $title) === 1 => 'vive-tracker-2-0',
            default => '',
        };
    }
}
