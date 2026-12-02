<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Test\Unit\Model\ModelKey;

use GhostFrog\Ebay\Model\Comps\Eligibility;
use GhostFrog\Ebay\Model\ModelKey\AppleDevices;
use GhostFrog\Ebay\Model\ModelKey\AppleMac;
use GhostFrog\Ebay\Model\ModelKey\Classifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Titles taken from live eBay UK listings in Effects Pedals (181222). */
final class PedalsTest extends TestCase
{
    #[DataProvider('cases')]
    public function testModelKey(string $title, string $expected, array $attrs = []): void
    {
        $classifier = new Classifier(new AppleMac(), new AppleDevices());
        self::assertSame($expected, $classifier->key('ebay-pedals', $title, $attrs));
    }

    public static function cases(): iterable
    {
        yield 'boss code' => ['Boss DS-1 Distortion Guitar Effects Pedal', 'pedal-boss-ds-1'];
        yield 'boss code without dash' => ['Boss DD3 Delay Pedal', 'pedal-boss-dd-3'];
        yield 'waza craft' => ['Boss BD-2W Waza Craft Blues Driver Overdrive Pedal', 'pedal-boss-bd-2w'];
        yield 'waza craft named only' => ['Boss DS-1 Waza Craft Distortion Pedal', 'pedal-boss-ds-1w'];
        yield 'waza made in japan stays waza' => ['Boss BD-2W Waza Craft Blues Driver Boxed Made In Japan', 'pedal-boss-bd-2w'];
        yield 'made in japan' => ['1980s Made In Japan - Vintage Boss DS-1 Distortion MIJ 80s', 'pedal-boss-ds-1-japan'];
        yield 'dd-3t is not dd-3' => ['Boss DD-3T Digital Delay', 'unknown'];
        yield 'dd3 t is not dd-3' => ['Boss DD3 t delay pedal', 'unknown'];
        yield 'rc-30 is not rc-3' => ['Boss RC-30 Dual Track Loop Station', 'unknown'];
        yield 'rc-300 is not rc-3' => ['Boss RC-300 Loop Station', 'unknown'];
        yield 'ds-1x is not ds-1' => ['Boss DS-1X Distortion Guitar Effects Pedal', 'unknown'];
        yield 'untracked waza' => ['Boss MT-2W Metal Zone Waza Craft Fully Boxed', 'unknown'];
        yield 'serial is not a suffix' => ['Boss Super Overdrive Sd-1 t058700029405', 'pedal-boss-sd-1'];
        yield 'anniversary edition' => ['Boss DS-1-4A 40th Anniversary Black Distortion Guitar Effects Pedal', 'unknown'];
        yield 'needs the maker' => ['Blues Driver (BD-2 Clone) Overdrive Guitar Effects Pedal', 'unknown'];
        yield 'brand item specific' => ['DS-1 Distortion Compact Pedal', 'pedal-boss-ds-1', ['Brand' => 'BOSS']];
        yield 'two pedals' => ['Boss DS-1 and SD-1 pedals', 'unknown'];
        yield 'big muff' => ['Electro-Harmonix Big Muff Pi NYC USA Fuzz Distortion Guitar Pedal - Boxed', 'pedal-ehx-big-muff-pi'];
        yield 'little big muff' => ['EHX Electro Harmonix Little Big Muff Pi Fuzz Distortion', 'unknown'];
        yield 'deluxe memory man' => ['EHX Deluxe Memory Man Delay Guitar pedal', 'pedal-ehx-memory-man-deluxe'];
        yield 'pog 2' => ['Electro-Harmonix EHX POG 2 Polyphonic Octave Generator Effects Pedal Boxed w/PSU', 'pedal-ehx-pog2'];
        yield 'phase 90 by code' => ['MXR M101 Phase 90 Analogue Phaser Guitar Effects Pedal Orange - Used', 'pedal-mxr-phase-90'];
        yield 'script phase 90' => ['MXR Script Phase 90 LED Analogue Phaser Pedal with box', 'pedal-mxr-phase-90-script'];
        yield 'evh phase 90' => ['MXR EVH90 Phase 90 Analogue Phaser Effects Pedal', 'unknown'];
        yield 'distortion plus' => ['MXR Distortion+ M104 Analogue Distortion Effects Pedal', 'pedal-mxr-distortion-plus'];
        yield 'ts9' => ['Ibanez TS9 Tube Screamer Overdrive Guitar Pedal', 'pedal-ibanez-ts9'];
        yield 'ts9dx is not ts9' => ['Ibanez TS9DX Turbo Tube Screamer', 'unknown'];
        yield 'ts808hw is not ts808' => ['Ibanez TS808HW Hand Wired Tube Screamer', 'unknown'];
        yield 'hall of fame 2' => ['TC Electronic Hall of Fame 2 Reverb Guitar Effects Pedal', 'pedal-tc-electronic-hall-of-fame-2'];
        yield 'hall of fame mini' => ['TC Electronic Hall of Fame 2 Mini Reverb', 'unknown'];
        yield 'timeline' => ['Strymon TimeLine Multidimensional Stereo Delay Guitar Effects Pedal', 'pedal-strymon-timeline'];
        yield 'timeline mx' => ['Strymon TimeLine MX Multi-Delay Effects Pedal', 'unknown'];
        yield 'ocd' => ['Fulltone OCD v1.7 Overdrive/Distortion Effects Pedal', 'pedal-fulltone-ocd'];
        yield 'ocd germanium' => ['Fulltone OCD GE Germanium Overdrive Custom Shop', 'unknown'];
        yield 'whammy 5' => ['Digitech Whammy 5 Polyphonic Pitch Shifter Guitar Pedal', 'pedal-digitech-whammy'];
        yield 'whammy dt' => ['DigiTech Whammy DT Digital Pitch Shifter Drop Tune Pedal', 'unknown'];
        yield 'dl4 mkii' => ['Line 6 DL4 MKII Delay Modeler Guitar Pedal', 'pedal-line6-dl4-mkii'];
        yield 'hx stomp xl' => ['Line 6 HX Stomp XL Multi-Effects', 'unknown'];
        yield 'ep booster' => ['Xotic EP Booster Analogue Booster Pedal for Electric Guitar & Bass', 'pedal-xotic-ep-booster'];
        yield 'morning glory' => ['JHS Pedals Morning Glory V4 Overdrive Pedal', 'pedal-jhs-morning-glory'];
        yield 'with power supply' => ['Line 6 HX Stomp with power supply', 'pedal-line6-hx-stomp'];
        yield 'power supply for' => ['BOSS DS-1 DISTORTION POWER SUPPLY (2 METER) ADAPTER UK 12V', 'unknown'];
        yield 'daisy chain' => ['BOSS DD-3 DIGITAL DELAY 5 WAY DAISY CHAIN POWER SPLITTER 9V', 'unknown'];
        yield 'mod kit' => ['Boss DS-1 Distortion Pedal DIY Mod Kit for Boss pedal', 'unknown'];
        yield 'keeley mod' => ['Boss DS-1 with Keeley Mod', 'unknown'];
        yield 'clone brand' => ['Mooer Ultra Drive Distortion (Keeley Mod DS-1 Clone)', 'unknown'];
        yield 'style' => ['Wampler Triumph Overdrive Boss SD-1 / DigiTech Bad Monkey Style Pedal', 'unknown'];
        yield 'pedalboard' => ['Loaded Pedaltrain Nano+ Guitar Board – BOSS DD-8, TS9, MXR Rockman X100', 'unknown'];
        yield 'battery cover' => ['Battery Cover for Ibanez/Maxon 9 Series TS9 Guitar Effects Pedal Replacement Lid', 'unknown'];
        yield 'box only' => ['Boss DS-1 Distortion Box Only', 'unknown'];
        yield 'job lot' => ['Job lot Boss pedals DS-1', 'unknown'];
        yield 'faulty keeps its key' => ['FAULTY Jim Dunlop MXR M101 Phase 90 guitar effects pedal orange READ', 'pedal-mxr-phase-90'];
    }

    public function testFaultyPedalsAreOnlyComparedWithFaultySales(): void
    {
        $classifier = new Classifier(new AppleMac(), new AppleDevices());
        $eligibility = new Eligibility($classifier);
        $group = static function (string $title) use ($classifier, $eligibility): ?array {
            return $eligibility->group([
                'source' => 'ebay-pedals', 'model_key' => $classifier->key('ebay-pedals', $title, []),
                'condition_grade' => 'B', 'raw_attrs' => '[]', 'title' => $title,
            ]);
        };

        self::assertSame(['pedal-mxr-phase-90', 'B'], $group('MXR Phase 90 Phaser Guitar Effects Pedal M101'));
        self::assertSame(['pedal-mxr-phase-90', 'F'], $group('FAULTY Jim Dunlop MXR M101 Phase 90 guitar effects pedal'));
        self::assertSame(['pedal-boss-rc-3', 'F'], $group('Boss RC-3 Loop Station - spares or repair'));
        self::assertSame(['pedal-boss-dd-7', 'F'], $group('BOSS Dd7 Digital Delay Electric Guitar Effects Pedal For Parts.'));
        self::assertSame(['pedal-boss-ds-1', 'F'], $group('Boss DS-1 Distortion untested'));
    }
}
