<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Model\Research;

/**
 * Reads the chassis or model and the part type from an RC parts title. Titles name several chassis when a
 * part fits more than one ("SCX24 / FCX24"), so the chassis is the one named first. Anything not matched is
 * "other".
 */
final class RcPrintParser
{
    public const OTHER = 'other';

    /** Chassis key => title pattern. More specific patterns come before ones they would otherwise match. */
    private const CHASSIS = [
        'tamiya-tt02' => '\btt[-\s]?02',
        'tamiya-tt01' => '\btt[-\s]?01',
        // A leading zero is required so M5 and M8 screws are not read as M-chassis.
        'tamiya-m05' => '\bm[-\s]?05\b',
        'tamiya-m06' => '\bm[-\s]?06\b',
        'tamiya-m08' => '\bm[-\s]?08\b',
        'tamiya-m-chassis' => '\bm[-\s]chassis\b',
        'tamiya-ta07' => '\bta[-\s]?07',
        'tamiya-trf' => '\btrf\b',
        'axial-scx24' => '\bscx[-\s]?24',
        'axial-scx10' => '\bscx[-\s]?10',
        'axial-scx6' => '\bscx[-\s]?6\b',
        'traxxas-trx4m' => '\btrx[-\s]?4[-\s]?m\b',
        'traxxas-trx4' => '\btrx[-\s]?4\b',
        'traxxas-slash' => '\bslash\b',
        'traxxas-xmaxx' => '\bx[-\s]?maxx\b',
        'traxxas-maxx' => '\bmaxx\b',
        'arrma-kraton' => '\bkraton\b',
        'arrma-typhon' => '\btyphon\b',
        'arrma-granite' => '\bgranite\b',
        'fms-fcx24' => '\bfcx[-\s]?24',
        'fms-fcx18' => '\bfcx[-\s]?18',
        'kyosho-mini-z' => '\bmini[-\s]?z\b',
        'wltoys-144001' => '\b144001\b',
        'wltoys-124019' => '\b124019\b',
        'mjx-hyper-go' => '\bhyper[-\s]?go\b',
        'element-enduro' => '\benduro\b',
        'redcat-gen8' => '\bgen[-\s]?8\b',
    ];

    /** Part type => title pattern, checked in this order; the first match wins. */
    private const PART_TYPES = [
        'gear_cover' => '\b(?:gear|spur|pinion|transmission|gearbox|diff)\s+(?:cover|guard)s?\b',
        'battery_tray' => '\bbattery\s+(?:tray|holder|box|mount|plate|strap|bracket|cage)s?\b|\bbattery\s+(?:relocation|relocator)\b',
        'servo_mount' => '\bservo\s+(?:mount|bracket|holder|plate|tray|relocation|relocator)s?\b',
        'body_mount' => '\bbody\s+(?:mount|post|clip|magnet|holder|support)s?\b|\bmagnetic\s+(?:body|shell)\b|\bshell\s+(?:mount|post|clip)s?\b|\bbody\s+mounting\b',
        'light_bucket' => '\blight\s+(?:bucket|cup|housing|pod)s?\b|\b(?:head|tail)\s*light\s+(?:bucket|cup|housing)s?\b|\bled\s+(?:bucket|cup|housing)s?\b|\blight\s+buckets?\b',
        'bumper' => '\bbumpers?\b',
        'brace' => '\bbraces?\b|\bbracing\b|\bstiffener\b',
        'interior' => '\binterior\b|\bcockpit\b|\bdash(?:board)?\b|\bseats?\b|\bsteering\s+wheel\b|\broll\s*cage\b|\bdriver\s+figure\b',
        'scale_accessory' => '\bscale\s+(?:accessor(?:y|ies)|detail|parts?|kit|items?)\b|\bjerry\s+cans?\b|\bfuel\s+cans?\b|\broof\s+racks?\b'
            . '|\bsand\s+ladders?\b|\bladders?\b|\bcool(?:er|box)\b|\btool\s*box(?:es)?\b|\bsnorkel\b|\bshovel\b|\baxe\b'
            . '|\b(?:number|license|licence)\s+plates?\b|\bmirrors?\b|\bspare\s+(?:wheel|tyre|tire)\b|\brock\s+sliders?\b'
            . '|\bmud\s*flaps?\b|\bfenders?\b|\bwinch\b|\bcrawler\s+accessor(?:y|ies)\b',
    ];

    public static function chassis(string $title): string
    {
        $best = self::OTHER;
        $bestAt = PHP_INT_MAX;
        foreach (self::CHASSIS as $key => $pattern) {
            if (preg_match('~' . $pattern . '~iu', $title, $match, PREG_OFFSET_CAPTURE) && $match[0][1] < $bestAt) {
                $best = $key;
                $bestAt = $match[0][1];
            }
        }
        return $best;
    }

    public static function partType(string $title): string
    {
        foreach (self::PART_TYPES as $type => $pattern) {
            if (preg_match('~' . $pattern . '~iu', $title)) {
                return $type;
            }
        }
        return self::OTHER;
    }

    /** @return string[] every part type, for filters */
    public static function partTypes(): array
    {
        return [...array_keys(self::PART_TYPES), self::OTHER];
    }
}
