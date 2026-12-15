<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Model\ModelKey\Rules;

final class Consoles extends Rule
{
    private static function asText($val): string
    {
        if ($val === null) {
            return '';
        }
        return mb_strtolower(trim(self::stringify($val)));
    }

    /**
     * Seller prose, listing metadata and URLs are left out: descriptions list every compatible platform
     * and words such as "provide" or "product", which made headsets and base consoles look like a PS5 Pro.
     */
    private const NOISY_ATTR = '~^(?:_|trading (?:description|conditiondescription|imageurls|primarycategory)|'
        . 'browse (?:image|seller|shipping|itemlocation|itemcreation|itemend|category))|url~i';

    private static function attrBlob(array $attrs): string
    {
        $parts = [];
        foreach ($attrs as $key => $value) {
            if (preg_match(self::NOISY_ATTR, (string)$key)) {
                continue;
            }
            if (is_array($value)) {
                array_push($parts, ...array_map(static fn($item) => self::asText($item), self::iterate($value)));
            } else {
                $parts[] = self::asText($value);
            }
        }
        return implode(' ', array_values(array_filter($parts, static fn($part) => $part)));
    }

    private static function blob(array $attrs, string $title): string
    {
        return trim(self::asText($title) . ' ' . self::attrBlob($attrs));
    }

    private static function extractStorage(array $attrs, string $title): string
    {
        $attrStorage = implode(' ', array_map(static fn($key) => self::asText(($attrs[$key] ?? null)), ['Storage Capacity', 'Storage', 'Size', 'Hard Drive Capacity', 'storage_gb']));
        $text = $attrStorage . ' ' . self::asText($title);
        if (self::search('\\b2\\s?(?:tb|terabytes?)\\b', $text)) {
            return '2tb';
        }
        if (self::search('\\b1\\s?(?:tb|terabytes?)\\b', $text)) {
            return '1tb';
        }
        if (self::search('\\b825\\s?gb\\b', $text)) {
            return '825gb';
        }
        if (self::search('\\b512\\s?gb\\b', $text)) {
            return '512gb';
        }
        if (self::search('\\b500\\s?gb\\b', $text)) {
            return '500gb';
        }
        $legacyMatch = self::search('\\b(320|250|120|60|40|20|12)\\s?gb\\b', $text);
        if ($legacyMatch) {
            return $legacyMatch->group(1) . 'gb';
        }
        return '';
    }

    private static function hasGameAttrs(array $attrs): bool
    {
        return self::any(['Game Name', 'Video Game Name', 'Genre', 'Rating'], static fn($key) => (in_array($key, $attrs, true)));
    }

    private static function hasConsoleAccessoryTypeAttrs(array $attrs): bool
    {
        $accessoryTypeKeys = [
            'Type',
            'Product Type',
            'Accessory Type',
            'Browse aspect Type',
            'Browse aspect Product Type',
            'Browse aspect Accessory Type',
        ];
        foreach ($accessoryTypeKeys as $key) {
            $value = ($attrs[$key] ?? null);
            $values = (is_array($value) ? $value : [$value]);
            foreach (self::iterate($values) as $item) {
                $text = self::asText($item);
                if (self::search('\\b(travel\\s+cases?|carrying\\s+cases?|carry\\s+cases?|protective\\s+cases?|hard\\s+cases?|memory\\s+cards?|usb\\s*-?\\s*cables?|controllers?|chargers?|headsets?|power\\s+adapters?|power\\s+supply)\\b', $text)) {
                    return true;
                }
            }
        }
        return false;
    }

    /** "Dust Cover for Xbox Series X Console": what follows "for" is the platform it fits, not the item. */
    private static function itemPart(string $titleText): string
    {
        return preg_split('~\\b(?:for|designed\\s+for|compatible\\s+with|fits)\\b~u', $titleText, 2)[0];
    }

    private static function hasConsoleHardwareSignal(string $titleText, string $text): bool
    {
        $titleText = self::itemPart($titleText);
        return (self::containsAny($titleText, [
            'console',
            'system',
            'handheld',
            'disc edition',
            'disk edition',
            'digital edition',
            'blu ray',
            'blu-ray',
            'tablet only',
            'oled model',
        ]) ?: (bool)((self::search('\\b(12|20|60|120|128|160|250|256|320|500|512|825)\\s?gb\\b|\\b(1|2)\\s?tb\\b', $titleText)
            // "Xbox Series X Bundle + Wired Controller". Other platforms' "bundle" is as often games as hardware.
            ?: self::search('\\bseries\\s*[xs]\\s+bundle\\b', $titleText)
            ?: self::search('\\bnintendo\\s+switch\\s+(lite|oled)\\b', $titleText) ?: self::search('\\b(?:with|including|incl\\.?)\\s+(?:a\\s+)?(?:console|system)\\b', $text))));
    }

    private static function looksLikeAccessoryOrSoftwareIntent(string $titleText, string $text, array $attrs): bool
    {
        $attrKeys = implode(' ', array_map(static fn($key) => self::asText($key), array_keys($attrs)));
        if (self::containsAny($attrKeys, ['game name', 'video game name', 'genre', 'rating'])) {
            return true;
        }
        if (self::hasConsoleAccessoryTypeAttrs($attrs)) {
            return true;
        }
        $hardwareSignal = self::hasConsoleHardwareSignal($titleText, $text);
        $accessoryPatterns = [
            '\\b(wall\\s+charger|usb\\s*-?\\s*c\\s+charger|charger\\s+cable|charging\\s+cable|usb\\s*-?\\s*c\\s+cable)\\b',
            '\\b(wireless\\s+controller|pro\\s+controller|controller\\s+for|gamepad\\s+for)\\b',
            '\\b(carrying\\s+case|protective\\s+case|messenger\\s+bag|travel\\s+bag|case\\s+for|bag\\s+for)\\b',
            '\\b(dock\\s+only|dock\\s+for|screen\\s+protector|sd\\s+card|memory\\s+card|stand\\s+for|grip\\s+for)\\b',
            '\\b(replacement\\s+part|replacement\\s+shell|replacement\\s+case)\\b',
            '\\b(console\\s+game|game\\s+cartridge|game\\s+card|video\\s+game|software\\s+only)\\b',
            '\\b(charger|cable|controller|gamepad|case|cover|shell|skin|sleeve|bag|dock|stand|mount|bracket|fan|cooler|remote|grip|game|software)\\b.{0,40}\\b(for|compatible with)\\b',
        ];
        return (!$hardwareSignal && self::any($accessoryPatterns, static fn($pattern) => self::search($pattern, $titleText)));
    }

    /**
     * Headsets, wheels, chargers and similar peripherals name every platform they work with. They are the
     * item unless a "with", "+", "plus" or "bundle" comes first, so "Xbox Series S With Headset" stays a
     * console while "Nintendo Switch & Switch Lite Car Charger" does not. "No charger" is not a peripheral.
     */
    private static function isPeripheral(string $titleText): bool
    {
        // Batteries, cameras and styluses are sold alone for every model, but sellers also list consoles with
        // an "Improved Battery" (the Switch V2) or a "Battery Pack". They are the item only when nothing before
        // them already names a console.
        $part = self::search('(?<!\\bimproved\\s)(?<!\\bextended\\s)\\b(?:batter(?:y|ies|ie)|\\d+\\s?mah|'
            . 'stylus(?:es)?|touch\\s+pens?|web-?cams?|cameras?|power\\s+banks?)\\b', $titleText);
        if ($part) {
            $before = mb_substr($titleText, 0, $part->start());
            if (!self::hasConsoleHardwareSignal($before, $before)
                && !self::search('\\b(?:with|plus|bundle|includ\\w*|incl?)\\b|\\bw/|\\+', $before)) {
                return true;
            }
        }
        $peripheral = self::search('(?<!\\bno\\s)(?<!\\bwithout\\s)\\b(?:headsets?|headphones?|earbuds?|earphones?|mixamp|'
            . 'racing\\s+wheel|steering\\s+wheel|usb\\s+hub|cooling\\s+fans?|charging\\s+(?:station|base|stand|dock)|'
            . 'keyboard|disc\\s+drive\\s+for|optical\\s+disc\\s+drive|chargers?|adapters?|hubs?|'
            . 'power\\s+(?:supply|supplies|suply|bricks?)|(?:storage\\s+)?expansion\\s+cards?)\\b'
            . '(?!\\s+(?:port|jack|socket|input))', $titleText);
        if (!$peripheral) {
            return false;
        }
        $before = mb_substr($titleText, 0, $peripheral->start());
        if (self::search('\\b(?:with|plus|bundle|includ\\w*|incl?|no)\\b|\\bw/|\\+', $before)) {
            return false;
        }
        // "Switch Lite Console and Charger", "Xbox 360 Console 250GB - Controller & Power Supply": the console
        // comes first and the peripheral is one of a list. "Xbox 360 Console 150W AC Power Adapter" is not.
        return !self::search('\\b(?:console|system|handheld|edition|\\d+\\s?(?:gb|tb))\\b.*(?:,|&|\\.\\s|\\s[-–|]\\s|\\band\\b|'
            . '\\b(?:controllers?|pads?|joy-?cons?|games?|dock)\\b)', $before);
    }

    /**
     * "Xbox Series X Black Ops 6 Console Wrap" is a wrap, not a console. A console sold with a skin on it
     * ("Home Console Camo Skin + Controller", "Console w/ Multicolour Skin") is still the console, so the
     * covering must be the item itself: straight after "console", or followed by "for" or "decal".
     */
    private static function isCovering(string $titleText): bool
    {
        $covering = '(?:skins?|wraps?|decals?|stickers?|vinyls?)';
        $match = self::search('\\b(?:consoles?|controllers?)\\s+' . $covering . '\\b'
            . '|\\b' . $covering . '\\s+(?:for|decal|sticker|set|kit)\\b', $titleText);
        if (!$match) {
            return false;
        }
        $before = mb_substr($titleText, 0, $match->start());
        return !self::search('\\b(?:with|plus|includ\\w*|incl?)\\b|\\bw/|\\+', $before);
    }

    private static function isAccessoryOrPart(string $text, bool $hardwareSignal = false): bool
    {
        $explicitAccessoryOrPart = self::containsAny($text, [
            'box only',
            'case only',
            'no console',
            'empty box',
            'insert only',
            'inserts only',
            'packaging only',
            'controller only',
            'controller pair',
            'controller pairs',
            'dock only',
            'accessory kit',
            'accessories kit',
            'sports accessories',
            'replacement shell',
            'replacement case',
            'mini fridge',
            'hard drive for',
            'hdd for',
            'replacement hard drive',
            'internal hard drive',
            'housing shell',
            'faceplate',
            'cover plate',
            'thumbstick',
            'joystick',
            'hdmi port',
            'battery for',
            'battery replacement',
            'replacement battery',
            'hac-003',
            'charging cable',
            'skin sticker',
            'guide button',
            'led sticker',
            'playstation portal',
            'remote player',
            'cronus zen',
            'joycons bundle',
            'joy-con bundle',
            'joycon only',
            'joy-cons only',
            'joycon pair',
            'joy-con pair',
            'disc drive attachment',
            'disc drive blu ray attachment',
            'game only',
            'console game',
            'game cartridge',
            'game card',
            'software only',
            'code in a box',
            'download code',
            'digital code',
        ]);
        if ($explicitAccessoryOrPart) {
            return true;
        }
        $accessoryUnlessHardware = self::containsAny($text, [
            'wireless controller',
            'wired controller',
            'joy-con controller',
            'power a controller',
            'wall charger',
            'usb-c charger',
            'usb c charger',
            'charging dock',
            'power supply',
            'messenger bag',
            'screen protector',
            'sd card',
            'memory card',
            'video game',
            // "Official Nintendo Licensed Product Switch 2 Joy-Con": Nintendo's own consoles are never
            // "licensed products".
            'licensed product',
            'officially licensed',
        ]);
        return ($accessoryUnlessHardware && !$hardwareSignal);
    }

    private static function looksLikeGameOnly(string $text, array $attrs): bool
    {
        if (self::hasGameAttrs($attrs)) {
            return true;
        }
        if (self::containsAny($text, [
            'cartridge',
            'steelbook',
            'artwork',
            'cover is',
            'pal english',
            'game for',
            'ps5 game',
            'ps4 game',
            'ps3 game',
            'xbox game',
            'switch game',
            'nintendo switch game',
            // Magazine and shop demo discs ("PS3 OPSM Blu-Ray Demo ... Not For Resale") name the console and
            // "Blu-Ray" but are software.
            'demo disc',
            'demo disk',
            'not for resale',
            'opsm',
        ]) || self::search('\\bdemo\\b.{0,30}\\b(19|20)\\d\\d\\b', $text)) {
            return true;
        }
        $hardwareSignal = (self::containsAny($text, [
            'console',
            'system',
            'handheld',
            'disc edition',
            'disk edition',
            'digital edition',
            'blu ray',
            'blu-ray',
            'with controller',
            'console only',
            'tablet only',
            'oled model',
        ]) ?: (bool)((self::search('\\b(12|20|60|120|160|250|320|500|512|825)\\s?gb\\b|\\b(1|2)\\s?tb\\b', $text) ?: self::search('\\bnintendo\\s+switch\\s+(lite|oled)\\b', $text) ?: self::search('\\bseries\\s*[xs]\\s+bundle\\b', $text))));
        $platformOnly = self::containsAny($text, [
            'playstation 5',
            'playstation 4',
            'playstation 3',
            'playstation vita',
            'ps5',
            'ps4',
            'ps3',
            'ps vita',
            'xbox one',
            'xbox series',
            'nintendo switch',
        ]);
        return ($platformOnly && !$hardwareSignal);
    }

    /** Words a console title uses besides the platform: models, colours, condition, faults and sale terms. */
    private const CONSOLE_TITLE_WORDS = [
        'nintendo', 'switch', 'sony', 'playstation', 'ps', 'vita', 'microsoft', 'xbox', 'one', 'series',
        'original', 'fat', 'phat', 'slim', 'pro', 'lite', 'oled', 'arcade', 'elite', 'jasper', 'falcon', 'xenon',
        'black', 'white', 'grey', 'gray', 'red', 'blue', 'neon', 'gold', 'silver', 'pink', 'purple', 'green',
        'yellow', 'orange', 'camo', 'matte', 'glossy', 'carbon', 'coral', 'turquoise', 'glacier', 'cosmic',
        'midnight', 'piano', 'jet', 'charcoal', 'robot',
        'working', 'works', 'worked', 'used', 'new', 'brand', 'sealed', 'boxed', 'unboxed', 'faulty', 'fault',
        'spares', 'spare', 'repairs', 'repair', 'parts', 'untested', 'tested', 'fully', 'good', 'great', 'very',
        'excellent', 'condition', 'mint', 'immaculate', 'clean', 'perfect', 'pristine', 'only', 'see',
        'description', 'desc', 'pic', 'pics', 'picture', 'pictures', 'photos', 'read', 'unpatched', 'patched',
        'modded', 'jailbroken', 'hackable', 'hacked', 'cfw', 'genuine', 'official', 'uk', 'pal', 'eu', 'eur',
        'european', 'version', 'japan', 'japanese', 'import', 'usa', 'ntsc', 'broken', 'cracked', 'screen',
        'damaged', 'dead', 'not', 'no', 'power', 'turns', 'on', 'off', 'fine', 'boots', 'screened', 'rrod',
        'ring', 'light', 'lights', 'error', 'needs', 'issue', 'issues', 'port', 'charging', 'hdmi', 'fan',
        'noisy', 'loud', 'overheating', 'the', 'a', 'an', 'for', 'or', 'to', 'in', 'of', 'is', 'it', 'as', 'but',
        'was', 'has', 'had', 'been', 'just', 'free', 'fast', 'postage', 'delivery', 'rare', 'games', 'case',
        'charger', 'controller', 'controllers', 'pad', 'pads', 'cables', 'leads', 'box', 'extras', 'dock',
        'disc', 'disk', 'digital', 'model', 'body', 'tablet', 'refurb', 'refurbished', 'firmware', 'fw', 'low',
        'factory', 'unopened', 'bnib', 'complete', 'cib', 'launch', 'ready', 'pre-order', 'preorder',
        'confirmed', 'hand', 'ship', 'played', 'briefly', 'few', 'times', 'never', 'terabyte', 'terrabyte', 'hd',
        'hdd', 'missing', 'cover', 'casing', 'stick', 'drift', 'bit', 'won', 'up', 'ylod', 'yld', 'boot', 'loop',
        'eject', 'debug', 'dev', 'kit', 'nice', 'everything', 'upgraded', 'warranty', 'wifi', 'wi-fi', 'plays',
        'dvd', 'cd', 'dualshock', 'dualsense', 'controls', 'titanium', 'crystal', 'cobalt', 'volcanic',
        'sterling', 'starlight', 'chroma', 'console', 'system', 'handheld', 'unit', 'tv', 'mode', 'collection',
        'stand', 'joy-con', 'joy-cons', 'joycon', 'joycons', 'accessories', 'super', 'gen', 'generation',
        'homebrew', 'region', 'offers', 'welcome', 'unwanted', 'gift', 'unlocked', 'once', 'couple', 'day',
        'days', 'lightly', 'barely', 'bearly', 'year', 'old', 'near', 'grade', 'rank', 'value', 'pack', 'cert',
        'opened', 'damage', 'sapphire', 'aqua', 'collecter', 'scratched', 'dirt', 'marks', 'reset', 'contents',
        'all', 'set', 'full', 'comes', 'cable', 'wires', 'charges', 'ejecting', 'removed', 'blod', 'button',
        'drive', 'sd', 'card', 'memory', 'pre-owned', 'owned', 'spairs', 'be',
    ];

    /** "Deluxe Edition" and "Game of the Year Edition" are editions of a game, not of a console. */
    private const GAME_EDITION = '~\b(?:deluxe|legendary|definitive|ultimate|gold|complete|standard|collector\'?s|'
        . 'goty|year|premium|launch|day\s+one)\s+edition\b~u';

    /**
     * "Nintendo Switch - Animal Crossing" and "Xbox 360 Halo 3 EUR Good Condition" are games: with no hardware
     * word in the title, any word that is not a platform, colour, condition or fault word names something else.
     * Sellers' item specifics ("Type: Handheld System") cannot decide it. What follows "+", "with", a comma or a
     * bracket is what comes with the item, so only the part before it is read.
     */
    private static function namesSomethingElse(string $titleText): bool
    {
        // "Switch 2 Mario Kart World Bundle", "PS4 Days of Play Edition": console bundles and editions name a game.
        // A storage size or a console model number ("HAC-001", "CUH-1216A") names the hardware.
        if (preg_match('~\bbundle\b|\b\d+\s?(?:gb|tb)\b|\b(?:hac|heg|hdh|cuh|cech|cfi|pchj?|dech|decr)[\s-]?\d~u',
            $titleText)
            || (preg_match('~\bedition\b~u', $titleText) && !preg_match(self::GAME_EDITION, $titleText))
        ) {
            return false;
        }
        $head = preg_split('~[+,(\[|/;:*]|\.(?:\s|$)|\s&\s|\bw/|\b(?:with|plus|incl\w*|and)\b~u', $titleText, 2)[0];
        preg_match_all('~[\p{L}\p{N}]+(?:-[\p{L}\p{N}]+)*~u', $head, $matches);
        foreach ($matches[0] as $word) {
            if (preg_match('~\d~', $word) || mb_strlen($word) === 1) {
                continue;
            }
            // "Refurb-A": a known word with a grade letter.
            $parts = array_filter(explode('-', $word), static fn(string $part): bool => mb_strlen($part) > 1);
            if (!in_array($word, self::CONSOLE_TITLE_WORDS, true)
                && array_diff($parts, self::CONSOLE_TITLE_WORDS) !== []
            ) {
                return true;
            }
        }
        return false;
    }

    /** "Pro" must name the console itself ("PS5 Pro"), not a "Pro Controller" or a word like "provide". */
    private static function isProModel(string $titleText, array $attrs, string $generation): bool
    {
        $pattern = '\\b(?:ps\\s*' . $generation . '|playstation\\s*' . $generation . ')\\s*(?:console\\s+)?pro\\b';
        if (self::search($pattern, $titleText)) {
            return true;
        }
        $model = ($attrs['Model'] ?? $attrs['model_name'] ?? null);
        foreach (is_array($model) ? $model : [$model] as $item) {
            if (self::search($pattern, self::asText($item))) {
                return true;
            }
        }
        return false;
    }

    private static function playstationKey(array $attrs, string $titleText, string $text, string $storage): string
    {
        $vita = (bool)self::search('\\bvita\\b', $text);
        if (!$vita && !self::containsAny($text, ['playstation', 'ps5', 'ps4', 'ps3'])) {
            return self::UNKNOWN_KEY;
        }
        if (self::search('\\b(playstation\\s*1|ps1|ps\\s*one)\\b', $titleText)) {
            return self::UNKNOWN_KEY;
        }
        if (self::search('\\b(playstation\\s*2|ps2)\\b', $titleText)) {
            return self::UNKNOWN_KEY;
        }
        // A whole word, so "PlayVital" accessories are not a PS Vita.
        if ($vita) {
            return 'sony-playstation-vita';
        }
        if ((str_contains($text, 'ps3')) || (str_contains($text, 'playstation 3'))) {
            return 'sony-playstation-3';
        }
        if ((str_contains($text, 'ps5')) || (str_contains($text, 'playstation 5'))) {
            // CFI-1xxx is the launch model, CFI-2xxx the Slim, CFI-7xxx the Pro; a trailing A is disc, B digital.
            // Read from the title only: item specifics often carry a catalogue model that is not the one sold.
            // Only when the title is the console: "CFI-1016A Mains Power Cable" names the console it fits.
            $cfi = self::namesConsoleItself($titleText)
                ? self::search('\\bcfi[\\s-]?([127])\\d{3}\\s?([ab])?\\b', $titleText) : null;
            if (($cfi && $cfi->group(1) === '7') || self::isProModel($titleText, $attrs, '5')) {
                return 'sony-playstation-5-pro-2tb';
            }
            $slim = $cfi ? $cfi->group(1) === '2' : (str_contains($text, 'slim'));
            $digital = (str_contains($text, 'digital'));
            $disc = self::containsAny($text, ['disc edition', 'disk edition', 'disc console', 'disk console',
                'disc version', 'blu ray', 'blu-ray']);
            if ($cfi && !$digital && !$disc) {
                $digital = $cfi->group(2) === 'b';
                $disc = $cfi->group(2) === 'a';
            }
            if ($cfi && !$storage && ($digital xor $disc)) {
                $storage = $slim ? '1tb' : '825gb';
            }
            if (!$storage || !($digital || $disc)) {
                return self::UNKNOWN_KEY;
            }
            // The 2025 Slim (CFI-21xx) also came with 825GB in some markets.
            if ($slim && ($storage !== '1tb') && !($cfi && $storage === '825gb')) {
                return self::UNKNOWN_KEY;
            }
            if (!$slim && ($storage !== '825gb')) {
                return self::UNKNOWN_KEY;
            }
            $edition = ($digital ? 'digital' : 'disc');
            if ($slim) {
                return 'sony-playstation-5-slim-' . $edition . '-' . $storage;
            }
            return 'sony-playstation-5-' . $edition . '-' . $storage;
        }
        if ((str_contains($text, 'ps4')) || (str_contains($text, 'playstation 4'))) {
            if (!$storage) {
                return self::UNKNOWN_KEY;
            }
            if (self::isProModel($titleText, $attrs, '4')) {
                $variant = 'pro';
            } else {
                if (str_contains($text, 'slim')) {
                    $variant = 'slim';
                } else {
                    $variant = 'base';
                }
            }
            if (!in_array($storage, ['500gb', '1tb', '2tb'], true)) {
                return self::UNKNOWN_KEY;
            }
            return 'sony-playstation-4-' . $variant . '-' . $storage;
        }
        return self::UNKNOWN_KEY;
    }

    /** "Series X|S", "Series X/S" and "X & S" name the platform family, not the console being sold. */
    private static function withoutFamilyName(string $text): string
    {
        return preg_replace('~\\b((?:series|one)\\s*)?x\\s*(?:\\||/|&|and)\\s*s\\b~iu', ' ', $text) ?? $text;
    }

    private static function xboxSeriesVariant(string $titleText, string $text): string
    {
        foreach (array_map(self::withoutFamilyName(...), [$titleText, $text]) as $candidate) {
            $seriesX = (bool)(self::search('\\bseries\\s*x\\b|\\bxbox\\s*x\\b', $candidate));
            $seriesS = (bool)(self::search('\\bseries\\s*s\\b|\\bxbox\\s*s\\b', $candidate));
            if ($seriesX && !$seriesS) {
                return 'x';
            }
            if ($seriesS && !$seriesX) {
                return 's';
            }
        }
        return '';
    }

    private static function xboxOneVariant(string $titleText, string $text): string
    {
        foreach (array_map(self::withoutFamilyName(...), [$titleText, $text]) as $candidate) {
            $oneX = (bool)(self::search('\\bone\\s*x\\b', $candidate));
            $oneS = (bool)(self::search('\\bone\\s*s\\b', $candidate));
            if ($oneX && !$oneS) {
                return 'x';
            }
            if ($oneS && !$oneX) {
                return 's';
            }
        }
        return 'base';
    }

    /**
     * The accessories are the item when nothing before them joins them to the console: "Nintendo Switch
     * Accessories", not "Nintendo Switch With A Case" or "Nintendo Switch 32GB And Accessories".
     */
    private static function sellsExtras(string $titleText): bool
    {
        $extras = self::search('\\b(?:accessor(?:y|ies)|bundle\\s+of|cases?|chargers?|cables?)\\b(?!\\s+(?:port|socket))', $titleText);
        if (!$extras) {
            return false;
        }
        $before = mb_substr($titleText, 0, $extras->start());
        return !self::search('\\b(?:with|plus|and|bundle|includ\\w*|incl?|comes|games?|joy-?cons?|dock|'
            . 'controllers?|edition|boxed)\\b|\\bw/|[+&,\\-–]', $before);
    }

    /** A model word or the model number on the label names a console as plainly as the word "console". */
    private static function namesModel(string $titleText): bool
    {
        return (bool)self::search('\\b(?:oled|lite|slim|pro|v[12]|switch\\s*2|series\\s*[xs]|one\\s*[xs]|360|'
            . 'ps[345]|playstation\\s*[345]|hac-?00\\d|heg-?001|hdh-?001|cfi-?\\d{4}|1540|1681|1787|1882|1883)\\b',
            $titleText);
    }

    /** A size can be assumed only when the title is the console, not a game or an accessory that names it. */
    private static function namesConsoleItself(string $titleText): bool
    {
        return self::hasConsoleHardwareSignal($titleText, $titleText)
            && !self::search('\\bvideo\\s+game\\b|\\bgame\\s+(?:disc|disk)\\b', $titleText);
    }

    private static function xboxKey(string $titleText, string $text, string $storage): string
    {
        if (!str_contains($text, 'xbox')) {
            return self::UNKNOWN_KEY;
        }
        if (str_contains($text, '360')) {
            if ($storage) {
                return 'microsoft-xbox-360-' . $storage;
            }
            return 'microsoft-xbox-360';
        }
        // The model number on the label beats the words: "Xbox One series s model 1681" is an Xbox One S.
        $model = self::search('\\b(1540|1681|1787|1882|1883)\\b', $titleText);
        $model = $model ? $model->group(1) : '';
        $oneVariant = ['1540' => 'base', '1681' => 's', '1787' => 'x'][$model] ?? null;
        $seriesVariant = ['1882' => 'x', '1883' => 's'][$model] ?? null;
        if ($seriesVariant !== null || ($oneVariant === null && str_contains($text, 'series'))) {
            $variant = $seriesVariant ?? self::xboxSeriesVariant($titleText, $text);
            if (!$variant) {
                return self::UNKNOWN_KEY;
            }
            // eBay catalogue titles leave out the drive. A Series X is 1TB unless it says 2TB; a Series S is
            // 512GB unless it is the 1TB Carbon Black. Without a size, the title must still name a console.
            if (!$storage && self::namesConsoleItself($titleText)) {
                $storage = ($variant === 'x' ? '1tb' : (str_contains($titleText, 'carbon black') ? '1tb' : '512gb'));
            }
            if (($variant === 'x') && (!in_array($storage, ['1tb', '2tb'], true))) {
                return self::UNKNOWN_KEY;
            }
            if (($variant === 's') && (!in_array($storage, ['512gb', '1tb'], true))) {
                return self::UNKNOWN_KEY;
            }
            // The Series X came as a disc console (1TB, or the 2TB Galaxy Black) and as the 1TB All-Digital
            // Edition, which sells for less, so the two are separate keys like the PS5's.
            if ($variant === 'x') {
                $digital = self::search('\\bdigital\\b', $titleText)
                    || self::search('\\ball[- ]?digital\\b|\\bdigital\\s+edition\\b', $text);
                if ($digital && $storage !== '1tb') {
                    return self::UNKNOWN_KEY;
                }
                return 'microsoft-xbox-series-x-' . ($digital ? 'digital' : 'disc') . '-' . $storage;
            }
            return 'microsoft-xbox-series-' . $variant . '-' . $storage;
        }
        if ($oneVariant !== null || str_contains($text, 'one')) {
            $variant = $oneVariant ?? self::xboxOneVariant($titleText, $text);
            // The One X only shipped with 1TB; the One and One S came in several sizes.
            if (!$storage && $variant === 'x' && self::namesConsoleItself($titleText)) {
                $storage = '1tb';
            }
            if (!$storage) {
                return self::UNKNOWN_KEY;
            }
            if (!in_array($storage, ['500gb', '1tb', '2tb'], true)) {
                return self::UNKNOWN_KEY;
            }
            return 'microsoft-xbox-one-' . $variant . '-' . $storage;
        }
        return self::UNKNOWN_KEY;
    }

    private static function switch2StructuredSignal(array $attrs): bool
    {
        foreach ([
            'Model',
            'Platform',
            'Compatible Product',
            'Browse aspect Model',
            'Browse aspect Platform',
            'Browse aspect Compatible Product',
            'model_name',
            'platform',
        ] as $key) {
            $value = ($attrs[$key] ?? null);
            $values = (is_array($value) ? $value : [$value]);
            foreach (self::iterate($values) as $item) {
                $text = self::asText($item);
                if (self::search('\\b(?:nintendo\\s+)?switch\\s*2\\b', $text)) {
                    return true;
                }
            }
        }
        return false;
    }

    private static function hasSwitch2TitleSignal(string $titleText): bool
    {
        return (bool)(self::search('\\b(?:nintendo\\s+)?switch\\s*2\\b', $titleText));
    }

    /**
     * The original Switch is valued by version and by what comes with it: a tablet on its own sells for far
     * less than one with Joy-Cons and the dock, and an unpatched v1 for more. Keys without a version
     * ("nintendo-switch-base", "-tablet-only", "-with-joycons") are kept for titles that do not say which.
     */
    private static function switchKey(array $attrs, string $titleText, string $text): string
    {
        // "Toggle switch", "transfer switch" and "switchless" are not Nintendo hardware.
        if (!self::search('\\bswitch\\b', $text) || !str_contains($text, 'nintendo')) {
            return self::UNKNOWN_KEY;
        }
        $included = self::switchIncluded($titleText);
        // The OLED and Switch 2 split off only what the title says is missing, or a tablet named with just its
        // Joy-Cons: "with Joy-Con" alone is how many full OLED kits are titled, so it is not read as no dock.
        $tabletOnly = match ($included) {
            'tablet-only' => '-tablet-only',
            'no-dock' => '-with-joycons',
            default => '',
        };
        // A model number in the title beats the words around it.
        $hac = self::search('\\bhac[\\s-]?001\\b', $titleText);
        // "Switch Lite ... HAC-001" or "Switch OLED HAC-001(-01)": the seller has the number or the name wrong.
        if ($hac && self::search('\\b(?:lite|oled)\\b|\\bswitch\\s*2\\b', $titleText)) {
            return self::UNKNOWN_KEY;
        }
        if (!$hac) {
            if (self::hasSwitch2TitleSignal($titleText)) {
                return 'nintendo-switch-2' . $tabletOnly;
            }
            if (self::search('\\bheg[\\s-]?001\\b', $titleText) || str_contains($text, 'oled')) {
                return 'nintendo-switch-oled' . $tabletOnly;
            }
            if (self::search('\\bhdh[\\s-]?001\\b', $titleText) || str_contains($text, 'lite')) {
                return 'nintendo-switch-lite';
            }
            if (self::switch2StructuredSignal($attrs)) {
                return 'nintendo-switch-2' . $tabletOnly;
            }
        }
        $version = '';
        if (self::search('\\bhac[\\s-]?001\\s*\\(?\\s*-\\s*01\\b|\\b(?:improved|extended|enhanced|longer|better)\\s+battery\\b'
            . '|\\bv2\\b|\\bversion\\s*2\\b|\\bmariko\\b|\\bred\\s+box\\b', $text)
        ) {
            $version = 'v2';
        } elseif ($hac || self::search('\\bhac[\\s-]?001\\b|\\bv1\\b|\\bversion\\s*1\\b|\\bunpatched\\b', $text)) {
            $version = 'v1';
        }
        $unpatched = $version === 'v1'
            && (bool)self::search('\\bun-?patched\\b|\\bhackable\\b|\\bcfw\\b|\\bjailbr[eo]ak', $text);

        $key = 'nintendo-switch' . ($version !== '' ? '-' . $version : '') . ($unpatched ? '-unpatched' : '');
        return match ($included) {
            'tablet-only' => $key . '-tablet-only',
            'with-joycons', 'no-dock' => $key . '-with-joycons',
            default => $version === '' ? $key . '-base' : $key,
        };
    }

    /**
     * What comes with a Switch: "tablet-only", "no-dock" (the title says the dock is missing, so the Joy-Cons
     * are taken to be there, or names only the tablet and its Joy-Cons), "with-joycons" (Joy-Cons named and
     * no dock), or "full".
     */
    private static function switchIncluded(string $titleText): string
    {
        if (self::search('\\b(?:console|tablet|unit|screen|handheld|system)\\s*(?:/\\s*tablet\\s*)?(?:only|alone)\\b'
            . '|\\b(?:console|tablet)\\b[^,(]{0,25}\\bonly\\b|\\b(?:no|without)\\s+(?:joy-?\\s?cons?|controllers?)\\b'
            . '|\\bjust\\s+the\\s+(?:console|tablet)\\b', $titleText)
        ) {
            return 'tablet-only';
        }
        // "No Dock, Charger, cables", "no docking station": a dock-less console still sells with its Joy-Cons.
        if (self::search('\\b(?:no|without)\\s+(?:the\\s+|a\\s+)?dock(?:ing)?(?:\\s+station)?\\b', $titleText)) {
            return 'no-dock';
        }
        $joyCons = (bool)self::search('\\bjoy-?\\s?cons?\\b|\\bcontrollers?\\b', $titleText);
        $kit = (bool)self::search('\\bdock(?:ing)?\\b|\\bcomplete\\b|\\bboxed\\b|\\bin\\s+box\\b|\\bbundle\\b|\\bfull\\s+(?:kit|set)\\b'
            . '|\\ball\\s+accessories\\b|\\bcharger\\b', $titleText);
        // "OLED Console Tablet ... with Joy-Con": the tablet and its Joy-Cons named with nothing else is a
        // console without its dock. Such an OLED sold for £67 and £100 against a £155 median for the rest.
        if ($joyCons && !$kit && self::search('\\btablet\\b', $titleText)) {
            return 'no-dock';
        }
        if ($joyCons && !$kit) {
            return 'with-joycons';
        }
        if (!$joyCons && !$kit && self::search('\\btablet\\b', $titleText)) {
            return 'tablet-only';
        }
        return 'full';
    }

    /** eBay's Video Game Consoles category. */
    private const CONSOLE_CATEGORY = '139971';

    /**
     * Enriched listings carry eBay's own category. One outside Video Game Consoles is an accessory, part or
     * game whatever its title names, such as a Switch Lite battery or a Switch OLED screen protector.
     */
    private static function inOtherCategory(array $attrs): bool
    {
        foreach (['Browse categoryId', 'Trading PrimaryCategoryID'] as $key) {
            $id = $attrs[$key] ?? null;
            if (is_scalar($id) && trim((string)$id) !== '') {
                return trim((string)$id) !== self::CONSOLE_CATEGORY;
            }
        }
        return false;
    }

    public static function consoleOrGameModelKey(array $attrs, string $title): ?string
    {
        $game = Games::key($attrs, $title);
        if ($game !== self::UNKNOWN_KEY) {
            return $game;
        }
        $titleText = self::asText($title);
        $text = self::blob($attrs, $title);
        $hardwareSignal = self::hasConsoleHardwareSignal($titleText, $text);
        // Accessories get keys of their own, so they are valued against each other and never as the console.
        if (self::isPeripheral($titleText) || self::isCovering($titleText)
            || self::looksLikeAccessoryOrSoftwareIntent($titleText, $text, $attrs)
            || self::isAccessoryOrPart($text, hardwareSignal: $hardwareSignal)
        ) {
            return ConsoleAccessories::key($title);
        }
        // A listing outside eBay's consoles category is an accessory, part or game whatever its title names.
        // One whose title still reads as a console (a seller's wrong category) is left unkeyed.
        if (self::inOtherCategory($attrs)) {
            return self::hasConsoleHardwareSignal($titleText, $titleText)
                ? self::UNKNOWN_KEY : ConsoleAccessories::key($title);
        }
        if (self::looksLikeGameOnly($text, $attrs)) {
            // "Xbox One Controllers" names a platform and no console, like a game title does.
            return self::hasGameAttrs($attrs) ? self::UNKNOWN_KEY : ConsoleAccessories::key($title, unmistakable: true);
        }
        $storage = self::extractStorage($attrs, $title);
        $key = self::playstationKey($attrs, $titleText, $text, $storage);
        if ($key === self::UNKNOWN_KEY) {
            $key = self::xboxKey($titleText, $text, $storage);
        }
        if ($key === self::UNKNOWN_KEY) {
            $key = self::switchKey($attrs, $titleText, $text);
        }
        $titleNamesConsole = self::hasConsoleHardwareSignal($titleText, $titleText);
        // "Xbox One Controllers" names no console and none of the phrases above: it may still be an accessory.
        if ($key === self::UNKNOWN_KEY && !$titleNamesConsole) {
            return ConsoleAccessories::key($title);
        }
        // A game whose seller filled in console item specifics.
        if (!$titleNamesConsole && self::namesSomethingElse($titleText)) {
            return self::UNKNOWN_KEY;
        }
        // "Nintendo Switch Accessories", "Xbox case and charger": the console key came from the seller's item
        // specifics, but the title sells the extras. Without a word or model number naming the console it is
        // not valued as one.
        if ($key !== self::UNKNOWN_KEY && !$titleNamesConsole && self::sellsExtras($titleText)
            && !self::namesModel($titleText)) {
            return self::UNKNOWN_KEY;
        }
        return $key;
    }
}
