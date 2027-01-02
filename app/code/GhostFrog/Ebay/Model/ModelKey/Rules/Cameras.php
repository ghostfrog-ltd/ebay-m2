<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Model\ModelKey\Rules;

final class Cameras extends Rule
{
    private static function clean($value): string
    {
        if ($value === null) {
            return '';
        }
        return mb_strtolower(trim(self::stringify($value)));
    }

    private static function attrBlob(array $attrs): string
    {
        $parts = [];
        foreach (array_values($attrs) as $value) {
            if (is_array($value)) {
                array_push($parts, ...array_map(static fn($item) => self::clean($item), self::iterate($value)));
            } else {
                $parts[] = self::clean($value);
            }
        }
        return implode(' ', array_values(array_filter($parts, static fn($part) => $part)));
    }

    private static function text(array $attrs, string $title): string
    {
        return trim(self::clean($title) . ' ' . self::attrBlob($attrs));
    }

    private static function isAccessoryOrNonCamera(string $text): bool
    {
        return self::containsAny($text, [
            'lens mod',
            'max lens',
            'media mod',
            'display mod',
            'light mod',
            'charger only',
            'battery only',
            'case only',
            'mount only',
            'housing only',
            'frame only',
            'floaty',
            'strap',
            'harness',
            'chest mount',
            'head strap',
            'waterproof case',
            'protective case only',
            'screen protector',
            'nd filter',
            'filter set',
            'mic adapter',
            'drone only',
            'gimbal only',
            'karma drone',
            'mavic',
            'phantom',
            'mini 4 pro',
            'mini 3 pro',
        ]);
    }

    private static function storage(string $title, array $attrs): string
    {
        $text = implode(' ', [
            self::clean($title),
            self::clean(($attrs['Flash Memory Installed'] ?? null)),
            self::clean(($attrs['Storage Capacity'] ?? null)),
            self::clean(($attrs['storage_gb'] ?? null)),
        ]);
        if (self::search('\\b128\\s?gb\\b', $text)) {
            return '128gb';
        }
        if (self::search('\\b64\\s?gb\\b', $text)) {
            return '64gb';
        }
        if (self::search('\\b32\\s?gb\\b', $text)) {
            return '32gb';
        }
        return '';
    }

    private static function goproKey(string $titleText, string $text): string
    {
        if ((!str_contains($text, 'gopro')) && (!str_contains($text, 'hero'))) {
            return self::UNKNOWN_KEY;
        }
        if (self::search('\\bgopro\\s+max\\b|\\bmax\\s+360\\b', $text)) {
            return 'gopro-max';
        }
        if (str_contains($text, 'fusion')) {
            return 'gopro-fusion';
        }
        if ((str_contains($text, 'hero 2018')) || self::search('\\bhero\\s+4k\\b', $titleText)) {
            return 'gopro-hero-2018';
        }
        $match = self::search('\\bhero\\s*([0-9]{1,2})(?:\\s*(?:\\+|plus))?(?=\\b|\\s|$)', $text);
        if (!$match) {
            return self::UNKNOWN_KEY;
        }
        $generation = intval($match->group(1));
        if (in_array($generation, [8, 9, 10, 11, 12, 13], true)) {
            if ((str_contains($titleText, 'mini')) && (in_array($generation, [11, 13], true))) {
                return 'gopro-hero' . $generation . '-mini';
            }
            return 'gopro-hero' . $generation;
        }
        if ($generation === 7) {
            if (str_contains($titleText, 'silver')) {
                return 'gopro-hero7-silver';
            }
            if (str_contains($titleText, 'white')) {
                return 'gopro-hero7-white';
            }
            if (str_contains($titleText, 'black')) {
                return 'gopro-hero7-black';
            }
            return self::UNKNOWN_KEY;
        }
        if ($generation === 6) {
            return 'gopro-hero6-black';
        }
        if ($generation === 5) {
            if (str_contains($titleText, 'session')) {
                return 'gopro-hero5-session';
            }
            return 'gopro-hero5-black';
        }
        if ($generation === 4) {
            if (str_contains($titleText, 'session')) {
                return 'gopro-hero4-session';
            }
            if (str_contains($titleText, 'silver')) {
                return 'gopro-hero4-silver';
            }
            if (str_contains($titleText, 'black')) {
                return 'gopro-hero4-black';
            }
            return self::UNKNOWN_KEY;
        }
        if ($generation === 3) {
            if ((str_contains($text, '+')) || (str_contains($text, 'plus'))) {
                return 'gopro-hero3plus';
            }
            return 'gopro-hero3';
        }
        return self::UNKNOWN_KEY;
    }

    private static function djiKey(string $titleText, string $text): string
    {
        if (!self::containsAny($text, ['dji', 'osmo', 'action 2', 'action 3', 'action 4', 'action 5', 'action 6'])) {
            return self::UNKNOWN_KEY;
        }
        if (self::search('\\bosmo\\s+pocket\\s*3\\b|\\bpocket\\s*3\\b', $text)) {
            return 'dji-osmo-pocket-3';
        }
        if (self::search('\\bosmo\\s*360\\b', $text)) {
            return 'dji-osmo-360';
        }
        if (self::search('\\baction\\s*2\\b', $text)) {
            return 'dji-action-2';
        }
        $match = self::search('\\b(?:osmo\\s+)?action\\s*([3-6])\\b', $text);
        if (!$match) {
            return self::UNKNOWN_KEY;
        }
        $generation = $match->group(1);
        if ($generation === '5') {
            return ((str_contains($titleText, 'pro')) ? 'dji-osmo-action-5-pro' : self::UNKNOWN_KEY);
        }
        return 'dji-osmo-action-' . $generation;
    }

    private static function insta360GoKey(string $titleText, array $attrs): string
    {
        $storage = self::storage($titleText, $attrs);
        if (self::search('\\bgo\\s*ultra\\b', $titleText)) {
            return 'insta360-go-ultra';
        }
        if (self::search('\\bgo\\s*3s\\b', $titleText)) {
            return ($storage ? 'insta360-go-3s-' . $storage : self::UNKNOWN_KEY);
        }
        if (self::search('\\bgo\\s*3\\b', $titleText)) {
            return ($storage ? 'insta360-go-3-' . $storage : self::UNKNOWN_KEY);
        }
        if (self::search('\\bgo\\s*2\\b', $titleText)) {
            return 'insta360-go-2';
        }
        return self::UNKNOWN_KEY;
    }

    private static function insta360Key(string $titleText, string $text, array $attrs): string
    {
        if ((!str_contains($text, 'insta360')) && (!str_contains($text, 'insta 360'))) {
            return self::UNKNOWN_KEY;
        }
        if (self::search('\\bone\\s*x2\\b', $titleText)) {
            return 'insta360-one-x2';
        }
        if (self::search('\\bone\\s*x\\b', $titleText)) {
            return 'insta360-one-x';
        }
        if (self::search('\\bone\\s*rs\\b', $titleText)) {
            if (str_contains($titleText, 'twin')) {
                return 'insta360-one-rs-twin';
            }
            return 'insta360-one-rs';
        }
        if (self::search('\\bone\\s*r\\b', $titleText)) {
            if (str_contains($titleText, 'twin')) {
                return 'insta360-one-r-twin';
            }
            return 'insta360-one-r';
        }
        foreach (['5', '4', '3', '2'] as $generation) {
            if (self::search('\\bx\\s*' . $generation . '\\b', $titleText)) {
                return 'insta360-x' . $generation;
            }
        }
        if (self::search('\\bace\\s*pro\\s*2\\b', $titleText)) {
            return 'insta360-ace-pro-2';
        }
        if (self::search('\\bace\\s*pro\\b', $titleText)) {
            return 'insta360-ace-pro';
        }
        if (self::search('\\bace\\b', $titleText)) {
            return 'insta360-ace';
        }
        $goKey = self::insta360GoKey($titleText, $attrs);
        if ($goKey !== self::UNKNOWN_KEY) {
            return $goKey;
        }
        return self::UNKNOWN_KEY;
    }

    private static function secondaryKey(string $titleText): string
    {
        if (str_contains($titleText, 'akaso')) {
            if (self::search('\\bek7000\\s+pro\\b', $titleText)) {
                return 'akaso-ek7000-pro';
            }
            if (str_contains($titleText, 'ek7000')) {
                return 'akaso-ek7000';
            }
            if (str_contains($titleText, 'brave 7 le')) {
                return 'akaso-brave-7-le';
            }
            if (str_contains($titleText, 'brave 7')) {
                return 'akaso-brave-7';
            }
            if (self::search('\\bv50\\b', $titleText)) {
                return 'akaso-v50';
            }
        }
        if (str_contains($titleText, 'drift ghost xl')) {
            return 'drift-ghost-xl';
        }
        if (str_contains($titleText, 'sjcam c300')) {
            return 'sjcam-c300';
        }
        return self::UNKNOWN_KEY;
    }

    public static function cameraDroneModelKey(array $attrs, string $title = ''): ?string
    {
        $safeAttrs = ($attrs ?: []);
        $titleText = self::clean($title);
        $text = self::text($safeAttrs, $title);
        if (self::isAccessoryOrNonCamera($text)) {
            return self::UNKNOWN_KEY;
        }
        // Read before the older rules, which would take a MAX 2 for a MAX or an X6 for whatever else is named.
        $successor = self::isForACamera($titleText) ? self::UNKNOWN_KEY : self::successorKey($titleText);
        if ($successor !== self::UNKNOWN_KEY) {
            return $successor;
        }
        foreach ([
            self::goproKey($titleText, $text),
            self::djiKey($titleText, $text),
            self::insta360Key($titleText, $text, $safeAttrs),
            self::secondaryKey($titleText),
        ] as $key) {
            if ($key !== self::UNKNOWN_KEY) {
                return $key;
            }
        }
        if (self::isForACamera($titleText)) {
            return self::UNKNOWN_KEY;
        }
        foreach ([
            self::goproTitleKey($titleText),
            self::djiTitleKey($titleText, $safeAttrs),
            self::insta360TitleKey($titleText),
            self::akasoTitleKey($titleText),
            self::driftTitleKey($titleText),
            self::sjcamTitleKey($titleText),
        ] as $key) {
            if ($key !== self::UNKNOWN_KEY) {
                return $key;
            }
        }
        return self::UNKNOWN_KEY;
    }

    /** Whether the title sells something made for a camera, or a part of one, rather than the camera. */
    private static function isForACamera(string $title): bool
    {
        return (bool)self::search(
            '\\bfor\\s+(?:the\\s+|all\\s+)?(?:dji|osmo|insta\\s?360|go\\s?pro|akaso|sjcam|drift|ghost|pocket|hero)'
            . '|\\bcompatible\\b|\\balternative\\b|\\bgo\\s?pro\\s+type\\b|\\bdecals?\\b|\\bphone\\s+(?:clip|holder)\\b'
            . '|\\b(?:cord|cable|pendant|protector|teleconverter|viewfinder|bacpac|steadicam)\\b|\\bcharging\\s+stand\\b'
            . '|\\bquick\\s+detach\\b|\\bmount\\s+base\\b|\\bextension\\s+(?:rod\\s+kit|pole)\\b|\\bcare\\s+refresh\\b'
            . '|\\b(?:box|accessories)\\s+only\\b|\\blens\\s+(?:kit|guard|module)\\b|\\bangle\\s+(?:lens|mod)\\b'
            . '|\\bbattery\\s+grip\\b|\\bframe\\s?tap\\b|\\brepair\\s+service\\b|\\bcontrol\\s+watch\\b|\\bdrones?\\b'
            . '|ładowarka|obudowa',
            $title
        );
    }

    /** Models whose name contains an older model's name. */
    private static function successorKey(string $title): string
    {
        $gopro = (bool)self::search('\\bgo\\s?pro', $title);
        if ($gopro && self::search('\\bmax\\s*2\\b(?!\\s*(?:x\\b|batter|spare|\\.))', $title)) {
            return 'gopro-max-2';
        }
        if ($gopro && self::search('\\bhero\\s*(?:4k\\s*)?\\(?2024\\b|\\bhero\\s+(?:compact|mini)\\s+waterproof\\b', $title)) {
            return 'gopro-hero-2024';
        }
        if (self::search('\\binsta\\s?360\\b', $title)) {
            if (self::search('\\bx\\s*6\\b', $title)) {
                return 'insta360-x6';
            }
            if (self::search('\\bace\\s*pro\\s*3\\b', $title)) {
                return 'insta360-ace-pro-3';
            }
        }
        return self::UNKNOWN_KEY;
    }

    /** GoPros goproKey() leaves: newer and older models, and titles such as "GoPro 12 Black" or "HERO10BLACK". */
    private static function goproTitleKey(string $title): string
    {
        if (!self::search('\\bgo\\s?pro', $title) || self::containsAny($title, ['akaso', 'apeman', 'sjcam', 'karma'])) {
            return self::UNKNOWN_KEY;
        }
        if (self::search('\\bmission\\s*1\\s*pro\\b', $title)) {
            return 'gopro-mission-1-pro';
        }
        if (self::search('\\bmission\\s*1\\b', $title)) {
            return 'gopro-mission-1';
        }
        if (self::search('\\bgo\\s?promax\\b', $title)) {
            return 'gopro-max';
        }
        if (str_contains($title, 'fusion')) {
            return 'gopro-fusion';
        }
        $generations = [];
        // CHDHX is GoPro's part number for a Black edition: CHDHX-901 is a HERO9, CHDHX-121 a HERO12.
        foreach ([
            '~\\b(?:go\\s?pro|hero)\\s*(?:hero\\s*)?(?:black\\s*)?(1[0-3]|[5-9])(?=\\s*(?:hero\\s*)?b[lr]ac?k)~',
            '~\\bgopro\\s?(1[0-3]|[89])\\b(?!\\s*(?:x\\b|batter|mount))~',
            '~\\bgopro([5-9])\\b~',
            '~\\bhero\\s*black\\s*(1[0-3]|[5-9])\\b~',
            '~\\b(?:go\\s?pro|cam|camera)\\s+black\\s*(1[0-3]|[5-9])\\b~',
            '~\\bcam(?:era)?\\s+(1[0-3]|[5-9])\\s?black~',
            '~\\bchdhx-?(1[0-3]|[5-9](?=0))~',
        ] as $pattern) {
            preg_match_all($pattern, $title, $found);
            array_push($generations, ...$found[1]);
        }
        if (self::search('\\bgo\\s?pro\\s?7\\b', $title) && str_contains($title, 'black')) {
            $generations[] = '7';
        }
        $generations = array_values(array_unique($generations));
        if (count($generations) > 1) {
            return self::UNKNOWN_KEY;
        }
        if ($generations !== []) {
            $generation = (int)$generations[0];
            return match (true) {
                $generation >= 8 => 'gopro-hero' . $generation
                    . (in_array($generation, [11, 13], true) && str_contains($title, 'mini') ? '-mini' : ''),
                str_contains($title, 'session') => $generation === 5 ? 'gopro-hero5-session' : self::UNKNOWN_KEY,
                default => 'gopro-hero' . $generation . '-black',
            };
        }
        if (self::search('\\bhero\\s*(?:hd\\s*)?session\\b', $title)) {
            return self::search('\\bsession\\s*4\\b', $title) ? 'gopro-hero4-session' : 'gopro-hero-session';
        }
        if (self::search('\\bhero\\s*2014\\b', $title)) {
            return 'gopro-hero-2014';
        }
        if (self::search('\\bhero\\s*2\\b(?!\\s*(?:x\\b|batter))', $title)) {
            return 'gopro-hero2';
        }
        // "HERO+", never "Hero + charger".
        if (self::search('\\bhero(?:\\+|\\s*\\+?\\s*plus\\b)', $title)) {
            return str_contains($title, 'lcd') || str_contains($title, 'touch') ? 'gopro-hero-plus-lcd' : 'gopro-hero-plus';
        }
        return self::UNKNOWN_KEY;
    }

    private static function djiTitleKey(string $title, array $attrs): string
    {
        if (!self::search('\\bc?dji\\b|\\bosmo\\b', $title) || str_contains($title, 'osmo mobile')) {
            return self::UNKNOWN_KEY;
        }
        if (self::search('\\bpocket\\s*(?:4|four)\\s*p(?:ro)?\\b', $title)) {
            return 'dji-osmo-pocket-4p';
        }
        if (self::search('\\bpocket\\s*(?:4|four)\\b', $title)) {
            return 'dji-osmo-pocket-4';
        }
        if (self::search('\\bpocket\\s*2(?!\\d)', $title)) {
            return 'dji-pocket-2';
        }
        if (self::search('\\bosmo\\s+pocket\\b(?!\\s*[2-9])|\\bot-?110\\b', $title)) {
            return 'dji-osmo-pocket';
        }
        if (self::search('\\bosmo\\s+nano\\b', $title)) {
            $storage = self::storage($title, $attrs);
            return $storage === '' ? self::UNKNOWN_KEY : 'dji-osmo-nano-' . $storage;
        }
        if (self::search('\\baction\\s*5\\s*pro\\b|\\boa5p01\\b', $title)) {
            return 'dji-osmo-action-5-pro';
        }
        if (self::search('\\baction\\s+cam(?:era)?\\s*2\\b(?!\\s*(?:x\\b|batter))', $title)) {
            return 'dji-action-2';
        }
        if (str_contains($title, 'action') && ($match = self::search('\\bosmo\\s*([346])\\b', $title))) {
            return 'dji-osmo-action-' . $match->group(1);
        }
        if (self::search('\\bosmo\\s+action\\b(?!\\s*\\d(?!k\\b|\\.))|\\bac001\\b|\\bosmact\\b', $title)) {
            return 'dji-osmo-action';
        }
        return self::UNKNOWN_KEY;
    }

    private static function insta360TitleKey(string $title): string
    {
        if (!self::search('\\binsta\\s?360', $title) || str_contains($title, 'antigravity')) {
            return self::UNKNOWN_KEY;
        }
        if ($match = self::search('\\bluna\\s+(ultra|pro)\\b', $title)) {
            return 'insta360-luna-' . $match->group(1);
        }
        if ($match = self::search('\\bgo\\s*3s\\s*(64|128)\\s*(?:k|gb?)\\b', $title)) {
            return 'insta360-go-3s-' . $match->group(1) . 'gb';
        }
        if (self::search('\\bevo\\b', $title)) {
            return 'insta360-evo';
        }
        if (self::search('\\binsta\\s?360\\s*go\\b(?!\\s*(?:\\d|ultra|action))', $title)) {
            return 'insta360-go';
        }
        if (self::search('\\binsta\\s?360\\s+one\\b(?!\\s*-?\\s*(?:x|r|rs|size)\\d*\\b)', $title)) {
            return 'insta360-one';
        }
        return self::UNKNOWN_KEY;
    }

    private static function akasoTitleKey(string $title): string
    {
        $match = str_contains($title, 'akaso')
            ? self::search('\\bbrave\\s*([4-8])(?:\\s*(pro|plus|le|elite)\\b|\\b)', $title) : null;
        return $match ? rtrim('akaso-brave-' . $match->group(1) . '-' . $match->group(2), '-') : self::UNKNOWN_KEY;
    }

    private static function driftTitleKey(string $title): string
    {
        $match = self::search('\\bdrift\\s+(?:innovation\\s+)?ghost[\\s-]*(xl|4k|s|x)\\b', $title);
        return $match ? 'drift-ghost-' . $match->group(1) : self::UNKNOWN_KEY;
    }

    /** A title naming two models could be either, or an accessory for both, so it gets no key. */
    private static function sjcamTitleKey(string $title): string
    {
        if (!str_contains($title, 'sjcam')) {
            return self::UNKNOWN_KEY;
        }
        preg_match_all('~\\b(sj\\d{1,4}x?|c[1-4]\\d0|m20|s10|a[1-5]0)\\s*(pro\\b|plus|\\+|air\\b|elite\\b|\\b)~', $title, $found, PREG_SET_ORDER);
        $keys = array_unique(array_map(
            static fn(array $model): string => rtrim('sjcam-' . $model[1] . '-' . ($model[2] === '+' ? 'plus' : $model[2]), '-'),
            $found
        ));
        return count($keys) === 1 ? reset($keys) : self::UNKNOWN_KEY;
    }
}
