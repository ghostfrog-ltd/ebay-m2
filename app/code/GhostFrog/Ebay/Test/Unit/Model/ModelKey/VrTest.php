<?php

declare(strict_types=1);

namespace GhostFrog\Ebay\Test\Unit\Model\ModelKey;

use GhostFrog\Ebay\Model\ModelKey\AppleDevices;
use GhostFrog\Ebay\Model\ModelKey\AppleMac;
use GhostFrog\Ebay\Model\ModelKey\Classifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Most titles are from live eBay UK listings in Virtual Reality (183067), December 2026. */
final class VrTest extends TestCase
{
    #[DataProvider('cases')]
    public function testModelKey(string $title, string $expected, array $attrs = []): void
    {
        self::assertSame($expected, $this->classifier()->key('ebay-vr', $title, $attrs));
    }

    public function testControllersAndPartsAreAccessories(): void
    {
        $flag = fn(string $title): ?string => $this->classifier()->columns('ebay-vr', $title, [])['is_accessory'];
        self::assertSame('1', $flag('Meta Quest 3 / 3s RIGHT Hand Controller'));
        self::assertSame('0', $flag('Meta Quest 3 512GB VR Headset with Controllers'));
    }

    private function classifier(): Classifier
    {
        return new Classifier(new AppleMac(), new AppleDevices());
    }

    public static function cases(): iterable
    {
        yield 'quest with controllers' => ['Meta Quest 3 512GB VR Headset + 2 Controllers', 'vr-meta-quest-3-512gb'];
        yield 'quest 3s' => ['Meta Quest 3S 128GB Standalone VR Headset with Touch Plus Controllers, USB-C', 'vr-meta-quest-3s-128gb'];
        yield 'misspelt quest' => ['Meta Occulus Quest 2 256GB Virtual Reality Headset Only', 'vr-meta-quest-2-256gb-headset-only'];
        yield 'question for quest' => ['Meta Question 3S Virtual Reality Headset 128GB', 'vr-meta-quest-3s-128gb-contents-unstated'];
        yield 'no storage' => ['Meta Quest 2 VR Headset + Controllers + BoboVR M2 Strap + Case & Accessories', 'vr-meta-quest-2'];
        yield 'storage from item specifics' => ['Meta Quest 2 VR Headset with Controllers', 'vr-meta-quest-2-128gb', ['Storage Capacity' => '128 GB']];
        yield 'a size never made' => ['Meta Quest 3S VR Headset 125gb with Controllers', 'vr-meta-quest-3s'];
        yield 'several sizes' => ['Meta Oculus Quest 2 VR Headset with controllers and Charger cable 64 GB 128 GB 256 GB', 'vr-meta-quest-2'];
        yield 'headset only' => ['Oculus Quest 2 Headset - 128GB - *UNIT ONLY*', 'vr-meta-quest-2-128gb-headset-only'];
        yield 'no controllers' => ['Meta Quest 3S 128GB VR Headset Boxed USB-C Cable No Controllers Working OK - 640', 'vr-meta-quest-3s-128gb-headset-only'];
        yield 'missing in a list' => ['Oculus Quest 2 Headset, no charger or controllers', 'vr-meta-quest-2-headset-only'];
        yield 'contents unstated' => ['Meta Quest 2 Standalone VR Headset, White', 'vr-meta-quest-2-contents-unstated'];
        yield 'controllers missing in the description' => ['Meta Quest 2 Standalone VR Headset, White', 'vr-meta-quest-2-headset-only', ['Trading Description' => 'Works well. Controllers are not included.']];
        yield 'controllers present in the description' => ['Meta Quest 2 Standalone VR Headset, White', 'vr-meta-quest-2', ['Trading Description' => 'Comes with both controllers and charger.']];
        yield 'controller missing its strap' => ['Sony PlayStation VR2 Headset & Controllers - White', 'vr-sony-psvr2', ['Trading Description' => 'Note : Left controller is missing the wrist strap as shown']];
        yield 'one controller missing' => ['Meta Quest 2 VR Headset', 'unknown', ['Trading Description' => 'The right controller is missing.']];
        yield 'one controller' => ['Oculus Meta Quest 2 128GB Headset - With Left Controller', 'unknown'];
        yield 'first quest' => ['Oculus Quest 64GB VR Gaming Headset + Controllers', 'vr-oculus-quest-1-64gb'];
        yield 'unnumbered quest' => ['Meta Quest Standalone VR Headset 120Hz White', 'unknown'];
        yield 'quest with a vive strap' => ['Meta Oculus Quest 64GB VR Headset w HTC Vive Deluxe Headstrap + VR Cover', 'unknown'];
        yield 'oculus go remote' => ['Oculus Go Standalone VR Headset 32GB White/Grey 60Hz with Controller', 'vr-oculus-go-32gb'];
        yield 'rift s is not the first rift' => ['Oculus Rift S, PC Powerd With Controllers', 'vr-oculus-rift-s'];
        yield 'rift kit' => ['Oculus Rift CV1 VR Headset, 2 Touch Controllers, 3 Sensors, Remote, Boxed Tested', 'vr-oculus-rift-cv1-full-kit'];
        yield 'vive kit' => ['HTC Vive VR Headset Kit w/ Controllers & Base Stations 90Hz 110° Black', 'vr-htc-vive-full-kit'];
        yield 'vive without stations' => ['HTC Vive Headset + Controllers + Deluxe Audio Strap, Lens Mod - No Base Stations', 'vr-htc-vive-with-controllers'];
        yield 'vive pro 2' => ['HTC Vive Pro 2 Virtual Reality Headset Full Kit Boxed', 'vr-htc-vive-pro-2-full-kit'];
        yield 'psvr' => ['Sony PlayStation VR CUH-ZVR2 120Hz Headset w/ Processor Unit & Cables', 'vr-sony-psvr'];
        yield 'psvr with move' => ['Sony PlayStation VR Headset, PS Camera, 2 Move Controller, Cables, Iron Man Game', 'vr-sony-psvr-with-move'];
        yield 'psvr2' => ['Sony PlayStation VR2 Headset with Sense Controllers White/Black', 'vr-sony-psvr2'];
        yield 'ps5 vr2' => ['PSVR2 HEADSET ONLY NO CONTROLLERS', 'vr-sony-psvr2-headset-only'];
        yield 'console with psvr' => ['Sony PlayStation 4 Pro with PSVR Playstation VR, Playstation Camera And Games', 'unknown'];
        yield 'vision pro' => ['Apple Vision Pro M5 256GB VR Headset Boxed with Battery, Knit Band & Cover', 'vr-apple-vision-pro-m5-256gb'];
        yield 'original box kept' => ['Oculus Quest 1 Virtual Reality Headset 128GB with Controllers and Original Box', 'vr-oculus-quest-1-128gb'];
        yield 'original box alone' => ['Meta Quest Pro 256GB Original Box', 'unknown'];
        yield 'left controller' => ['Oculus/Meta Quest 2 Left Hand Touch Controller White (Model LX39EM)', 'accessory-vr-quest-2-controller-left'];
        yield 'quest 3 and 3s share a controller' => ['Meta Quest 3 / 3s RIGHT Hand Controller Barely Used Fully Working', 'accessory-vr-quest-3-controller-right'];
        yield 'pro controller' => ['Genuine Meta Quest Touch Pro Controller - Left hand only', 'accessory-vr-touch-pro-controller-left'];
        yield 'controller pair' => ['HP Reverb G2 PC Virtual Reality VR Replacement CONTROLLERS (Left & Right)', 'accessory-vr-reverb-g2-controller-pair'];
        yield 'a lot of controllers' => ['14x Meta Oculus 2 Untested Controller Bundle 7 Left & 7 Right - See Description', 'unknown'];
        yield 'controller grips' => ['KIWI design G4 Pro Controller Grip for Meta Quest Touch Plus Controllers Black', 'unknown'];
        yield 'official strap' => ['Meta Quest 3 / 3s Elite Strap Headstrap - Official VR Head Strap **VGC', 'accessory-vr-quest-3-elite-strap'];
        yield 'strap with battery' => ['Meta Quest 3 - Elite Strap With Battery', 'accessory-vr-quest-3-elite-strap-battery'];
        yield 'strap without battery' => ['Meta Quest 3 Elite Strap Non-Battery Version Genuine Official New Sealed', 'accessory-vr-quest-3-elite-strap'];
        yield 'third-party strap' => ['KIWI design Elite Strap with Battery 6400 mAh Compatible with Meta Quest 3 Acces', 'unknown'];
        yield 'base stations' => ['Valve Index / HTC Vive Base Station 2.0 Pair - (Lighthouses) No Power Leads', 'accessory-vr-base-station-2-0-pair'];
        yield 'base station charger' => ['HTC Vive Base Station Lighthouse Charger TC NE30W UK Power Supply Adaptor 12v', 'unknown'];
        yield 'spare part' => ['Meta Oculus Quest 2 Motherboard 128gb with Heatsink. Read Description Below', 'unknown'];
        yield 'phone viewer' => ['Samsung Gear VR SM-R324 Smartphone VR Headset w/ Controller, Extra Lenses Black', 'unknown'];
        yield 'job lot' => ['Meta Quest 2 VR Headset x20 Job Lot Untested Spares Repairs Headsets Only', 'unknown'];
        yield 'box only' => ['Meta Quest 3 512gb 128gb - Box Only - No Sleeve', 'unknown'];
    }
}
